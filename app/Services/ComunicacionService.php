<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Dates;
use App\Core\Queue;
use App\Core\QueryBuilder;
use App\Models\CampanaComunicacion;
use App\Models\Mensaje;
use App\Models\Votante;

/**
 * Logica de los envios de comunicacion.
 *
 * Reune lo que en el sistema anterior vivia repartido entre
 * EnviarCampanaMasivaJob, EnviarMensajeJob y ActualizarEstadoMensajeJob:
 * sustituir las variables del contenido, resolver la audiencia, crear los
 * mensajes y recalcular las cifras del envio cuando llegan los acuses de
 * los proveedores.
 *
 * El transporte real (SES, Twilio, WhatsApp) no esta aqui: cada mensaje
 * queda 'pendiente' y con su trabajo encolado en `jobs`, a la espera de
 * los servicios de proveedor y del proceso trabajador. Es la frontera que
 * el plan de migracion fija entre esta fase y las fases 6 y 9.
 */
final class ComunicacionService
{
    /** Cola por la que salen los mensajes uno a uno. */
    public const COLA_MENSAJES = 'mensajes';

    /** Mensajes por segundo que se dejan disponibles en la cola. */
    private const RITMO_POR_SEGUNDO = 10;

    /** Filas que se insertan por sentencia al materializar una audiencia. */
    private const LOTE = 500;

    /**
     * Sustituye las variables del contenido con los datos del votante.
     *
     * Son las mismas seis del sistema anterior, con la misma sintaxis de
     * dobles llaves, para que las plantillas ya escritas sigan sirviendo.
     */
    public function reemplazarVariables(string $contenido, Votante $votante): string
    {
        $municipio = $votante->municipio;
        $departamento = $municipio === null ? null : $municipio->departamento;

        $variables = [
            '{{nombre}}' => (string) ($votante->getAttribute('primer_nombre') ?? ''),
            '{{apellido}}' => (string) ($votante->getAttribute('primer_apellido') ?? ''),
            '{{nombre_completo}}' => (string) $votante->getAttribute('nombre_completo'),
            '{{documento}}' => (string) ($votante->getAttribute('documento') ?? ''),
            '{{municipio}}' => (string) ($municipio?->getAttribute('nombre') ?? ''),
            '{{departamento}}' => (string) ($departamento?->getAttribute('nombre') ?? ''),
        ];

        return str_replace(array_keys($variables), array_values($variables), $contenido);
    }

    /**
     * Contenido final de un mensaje masivo para un titular: variables resueltas y, en los correos, la instruccion y el
     * enlace de baja (variable {{enlace_baja}} si la plantilla la trae; si no, un pie al final del correo).
     */
    public function contenidoParaEnvio(string $canal, string $contenidoBase, Votante $votante): string
    {
        $contenido = $this->reemplazarVariables($contenidoBase, $votante);

        if ($canal !== 'email') {
            return str_replace('{{enlace_baja}}', '', $contenido);
        }

        $url = EnlaceBajaService::generar((int) $votante->getKey(), 'email');

        if (str_contains($contenido, '{{enlace_baja}}')) {
            return str_replace('{{enlace_baja}}', $url ?? '', $contenido);
        }

        return $contenido . EnlaceBajaService::pieDeBaja($url);
    }

    /** Columna de contacto que corresponde a cada canal. */
    public function columnaDestinatario(string $canal): string
    {
        return $canal === 'email' ? 'email' : 'telefono';
    }

    /**
     * Audiencia del envio: los votantes del segmento si lo hay, y si no
     * todos los de la campana electoral, siempre descartando a quien no
     * tenga el dato de contacto que el canal necesita y a quien no haya
     * autorizado recibir comunicaciones (Ley 1581 de 2012).
     *
     * Solo acepta_comunicaciones = 1 pasa: NULL y 0 se tratan como "sin
     * autorizacion", porque la ley exige autorizacion previa y no su
     * ausencia de objecion.
     */
    public function audiencia(CampanaComunicacion $envio): QueryBuilder
    {
        // Regla unica de consentimiento (ConsentimientoService::sqlMotivoExclusion): autorizacion vigente, sin baja
        // general ni del canal, y estado contactable. El mismo CASE se usa para contar y explicar las exclusiones.
        return $this->audienciaConContacto($envio)
            ->whereRaw(ConsentimientoService::sqlMotivoExclusion('votantes', (string) $envio->getAttribute('canal')) . ' IS NULL');
    }

    /**
     * Cuantos votantes con dato de contacto quedan fuera del envio por no
     * haber autorizado comunicaciones (acepta_comunicaciones 0 o NULL).
     */
    public function contarExcluidosPorAutorizacion(CampanaComunicacion $envio): int
    {
        return $this->audienciaConContacto($envio, false)
            ->whereRaw(ConsentimientoService::sqlMotivoExclusion('votantes', (string) $envio->getAttribute('canal')) . ' IS NOT NULL')
            ->count();
    }

    /**
     * Excluidos del envio con su motivo (con dato de contacto pero sin derecho a recibirlo).
     *
     * @return array<string, int> motivo => cantidad (solo los que tienen al menos uno)
     */
    public function desgloseExcluidos(CampanaComunicacion $envio): array
    {
        $motivo = ConsentimientoService::sqlMotivoExclusion('votantes', (string) $envio->getAttribute('canal'));
        $filas = $this->audienciaConContacto($envio, false)
            ->whereRaw($motivo . ' IS NOT NULL')
            ->selectRaw($motivo . ' AS motivo, COUNT(*) AS n')
            ->groupBy('motivo')
            ->get();
        $r = [];

        foreach ($filas as $fila) {
            $r[(string) $fila->getAttribute('motivo')] = (int) $fila->getAttribute('n');
        }

        ksort($r);

        return $r;
    }

    /** Audiencia con dato de contacto, autorizada o no. */
    private function audienciaConContacto(CampanaComunicacion $envio, bool $relaciones = true): QueryBuilder
    {
        $query = $relaciones ? Votante::with('municipio.departamento') : Votante::query();
        $columna = $this->columnaDestinatario((string) $envio->getAttribute('canal'));

        $segmentoId = $envio->getAttribute('segmento_id');

        if ($segmentoId !== null) {
            // Los votantes del segmento, cruzando su pivote.
            $query->join('segmento_votante', 'segmento_votante.votante_id', '=', 'votantes.id')
                ->where('segmento_votante.segmento_id', '=', (int) $segmentoId);
        } else {
            $query->where('votantes.campana_id', '=', (int) $envio->getAttribute('campana_id'));
        }

        return $query
            ->whereNotNull('votantes.' . $columna)
            ->where('votantes.' . $columna, '!=', '')
            ->orderBy('votantes.id');
    }

    /** Votantes que un envio dejo fuera por falta de autorizacion. */
    public function excluidosDelEnvio(CampanaComunicacion $envio): int
    {
        $config = $envio->getAttribute('configuracion');

        return is_array($config) ? (int) ($config['excluidos_sin_autorizacion'] ?? 0) : 0;
    }

    /**
     * Excluidos del envio por motivo, tal como los dejo materializar() (motivo => cantidad).
     *
     * @return array<string, int>
     */
    public function motivosDelEnvio(CampanaComunicacion $envio): array
    {
        $config = $envio->getAttribute('configuracion');
        $motivos = is_array($config) && is_array($config['excluidos_por_motivo'] ?? null) ? $config['excluidos_por_motivo'] : [];

        return array_map('intval', $motivos);
    }

    /** Texto corto con el desglose de excluidos ("Sin autorizacion para recibir comunicaciones: 3; ..."), o '' si no hubo. */
    public function textoExcluidosPorMotivo(CampanaComunicacion $envio): string
    {
        $partes = [];

        foreach ($this->motivosDelEnvio($envio) as $motivo => $n) {
            $partes[] = (ConsentimientoService::MOTIVOS_EXCLUSION[$motivo] ?? $motivo) . ': ' . $n;
        }

        return $partes === [] ? '' : ' (' . implode('; ', $partes) . ')';
    }

    /**
     * Crea los mensajes del envio y encola su transporte.
     *
     * Devuelve cuantos mensajes quedaron creados. Si la audiencia esta
     * vacia, el envio se cierra como 'completada' con cero destinatarios,
     * igual que hacia el trabajo masivo anterior.
     */
    public function materializar(CampanaComunicacion $envio): int
    {
        $canal = (string) $envio->getAttribute('canal');
        $columna = $this->columnaDestinatario($canal);
        $contenidoBase = (string) $envio->getAttribute('contenido');
        $asuntoBase = $envio->getAttribute('asunto');

        $creados = 0;
        $pendientes = [];
        $ahora = Dates::nowString();

        // Se anota cuantos se dejan fuera por no tener autorizacion, para
        // que quien lanza el envio sepa por que la cifra es menor.
        $excluidos = $this->contarExcluidosPorAutorizacion($envio);
        $config = $envio->getAttribute('configuracion');
        $config = is_array($config) ? $config : [];
        $config['excluidos_sin_autorizacion'] = $excluidos;
        $config['excluidos_por_motivo'] = $excluidos > 0 ? $this->desgloseExcluidos($envio) : [];
        $envio->update(['configuracion' => $config]);

        /** @var list<Votante> $votantes */
        $votantes = $this->audiencia($envio)->get();

        foreach ($votantes as $votante) {
            $destinatario = (string) ($votante->getAttribute($columna) ?? '');

            if ($destinatario === '') {
                continue;
            }

            $pendientes[] = [
                'campana_comunicacion_id' => $envio->getKey(),
                'votante_id' => $votante->getKey(),
                'canal' => $canal,
                'destinatario' => $destinatario,
                'asunto' => is_string($asuntoBase) && $asuntoBase !== ''
                    ? $this->reemplazarVariables($asuntoBase, $votante)
                    : null,
                'contenido' => $this->contenidoParaEnvio($canal, $contenidoBase, $votante),
                'estado' => 'pendiente',
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];

            if (count($pendientes) >= self::LOTE) {
                $creados += $this->insertarLote($pendientes);
                $pendientes = [];
            }
        }

        if ($pendientes !== []) {
            $creados += $this->insertarLote($pendientes);
        }

        if ($creados === 0) {
            $envio->update([
                'estado' => 'completada',
                'fecha_fin_envio' => $ahora,
                'total_destinatarios' => 0,
            ]);

            return 0;
        }

        $envio->update(['total_destinatarios' => $creados]);
        $this->encolarMensajesPendientes($envio);

        return $creados;
    }

    /** Encola un trabajo de transporte por cada mensaje pendiente del envio. */
    public function encolarMensajesPendientes(CampanaComunicacion $envio): int
    {
        $ids = Mensaje::where('mensajes.campana_comunicacion_id', '=', $envio->getKey())
            ->where('mensajes.estado', '=', 'pendiente')
            ->orderBy('mensajes.id')
            ->pluck('mensajes.id');

        $lotes = array_map(
            static fn ($id): array => ['mensaje_id' => (int) $id],
            $ids
        );

        return Queue::pushMany('comunicacion:enviar-mensaje', $lotes, self::COLA_MENSAJES, self::RITMO_POR_SEGUNDO);
    }

    /** Encola el transporte de un solo mensaje. */
    public function encolarMensaje(Mensaje $mensaje): int
    {
        return Queue::push(
            'comunicacion:enviar-mensaje',
            ['mensaje_id' => (int) $mensaje->getKey()],
            self::COLA_MENSAJES
        );
    }

    /**
     * Aplica a un mensaje el acuse de su proveedor.
     *
     * $evento es uno de: enviado, entregado, fallido, rebotado, abierto,
     * click, queja. Los tres ultimos no son estados de entrega -el ENUM de
     * la tabla no los admite, y escribirlos ahi hacia fallar el trabajo del
     * sistema anterior-, asi que se registran con sus propias fechas y
     * contadores sin tocar 'estado'.
     *
     * @param array<string, mixed> $metadata
     */
    public function aplicarAcuse(Mensaje $mensaje, string $evento, array $metadata = []): void
    {
        $ahora = Dates::nowString();
        $cambios = [];

        switch ($evento) {
            case 'enviado':
                $cambios['estado'] = 'enviado';
                $cambios['fecha_envio'] = $mensaje->getAttribute('fecha_envio') === null
                    ? $ahora
                    : Dates::toSql($mensaje->getAttribute('fecha_envio'));
                break;

            case 'entregado':
                $cambios['estado'] = 'entregado';
                $cambios['fecha_entrega'] = $ahora;
                break;

            case 'fallido':
            case 'rebotado':
                $cambios['estado'] = $evento;

                if (isset($metadata['error']) && is_scalar($metadata['error'])) {
                    $cambios['error_mensaje'] = (string) $metadata['error'];
                }
                break;

            case 'abierto':
                // Solo la primera apertura sella la fecha; el contador sube
                // en cada una.
                if ($mensaje->getAttribute('fecha_apertura') === null) {
                    $cambios['fecha_apertura'] = $ahora;
                }

                $cambios['numero_aperturas'] = ((int) $mensaje->getAttribute('numero_aperturas')) + 1;
                break;

            case 'click':
                if ($mensaje->getAttribute('fecha_click') === null) {
                    $cambios['fecha_click'] = $ahora;
                }

                $cambios['numero_clicks'] = ((int) $mensaje->getAttribute('numero_clicks')) + 1;
                break;

            case 'queja':
                // Una queja por correo no deseado no es un rebote: el
                // mensaje si llego. Se deja constancia sin cambiar el
                // estado de entrega.
                $cambios['error_mensaje'] = 'El destinatario marco el mensaje como no deseado.';
                break;

            default:
                return;
        }

        if ($metadata !== []) {
            $actual = $mensaje->getAttribute('metadata_proveedor');
            $cambios['metadata_proveedor'] = array_merge(
                is_array($actual) ? $actual : [],
                $metadata
            );
        }

        $mensaje->update($cambios);

        $envioId = $mensaje->getAttribute('campana_comunicacion_id');

        if ($envioId !== null) {
            $this->recalcularEnvio((int) $envioId);
        }
    }

    /**
     * Rehace las cifras del envio masivo a partir de sus mensajes, y lo
     * cierra cuando ninguno sigue en camino.
     */
    public function recalcularEnvio(int $envioId): void
    {
        /** @var CampanaComunicacion|null $envio */
        $envio = CampanaComunicacion::find($envioId);

        if ($envio === null) {
            return;
        }

        $fila = Database::connection()->selectOne(
            'SELECT COUNT(*) AS total,'
            . " SUM(CASE WHEN `estado` = 'enviado' THEN 1 ELSE 0 END) AS enviados,"
            . " SUM(CASE WHEN `estado` = 'entregado' THEN 1 ELSE 0 END) AS entregados,"
            . " SUM(CASE WHEN `estado` IN ('fallido', 'rebotado') THEN 1 ELSE 0 END) AS fallidos,"
            . ' SUM(CASE WHEN `fecha_apertura` IS NOT NULL THEN 1 ELSE 0 END) AS abiertos,'
            . ' SUM(CASE WHEN `fecha_click` IS NOT NULL THEN 1 ELSE 0 END) AS clicks'
            . ' FROM `mensajes` WHERE `campana_comunicacion_id` = ?',
            [$envioId]
        );

        $total = (int) ($fila['total'] ?? 0);
        $enviados = (int) ($fila['enviados'] ?? 0);
        $entregados = (int) ($fila['entregados'] ?? 0);
        $fallidos = (int) ($fila['fallidos'] ?? 0);
        $abiertos = (int) ($fila['abiertos'] ?? 0);
        $clicks = (int) ($fila['clicks'] ?? 0);

        // 'enviado' y 'entregado' son dos momentos del mismo mensaje: el
        // total enviado es la suma de ambos.
        $totalEnviados = $enviados + $entregados;

        $cambios = [
            'total_enviados' => $totalEnviados,
            'total_entregados' => $entregados,
            'total_fallidos' => $fallidos,
            'total_abiertos' => $abiertos,
            'total_clicks' => $clicks,
            'tasa_entrega' => $totalEnviados > 0 ? round(($entregados / $totalEnviados) * 100, 2) : 0,
            'tasa_apertura' => $entregados > 0 ? round(($abiertos / $entregados) * 100, 2) : 0,
        ];

        // Cerrado cuando ningun mensaje sigue pendiente ni en transito. La
        // columna real es fecha_fin_envio; el sistema anterior escribia
        // 'fecha_completada', que no existe, y la descartaba en silencio.
        if ($total > 0 && $total === $totalEnviados + $fallidos) {
            $cambios['estado'] = 'completada';
            $cambios['fecha_fin_envio'] = Dates::nowString();
        }

        $envio->update($cambios);
    }

    /**
     * Tasa de clicks del envio. No se guarda en la tabla -no hay columna
     * para ella- pero las estadisticas la publican.
     */
    public function tasaClicks(CampanaComunicacion $envio): float
    {
        $abiertos = (int) $envio->getAttribute('total_abiertos');

        if ($abiertos <= 0) {
            return 0.0;
        }

        return round(((int) $envio->getAttribute('total_clicks') / $abiertos) * 100, 2);
    }

    /** @param list<array<string, mixed>> $filas */
    private function insertarLote(array $filas): int
    {
        return Mensaje::query()->insertMany($filas);
    }
}

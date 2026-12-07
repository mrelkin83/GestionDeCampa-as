# Banco de pruebas de E-14

Fotos **reales** de formularios E-14 con sus valores correctos, para medir la
lectura con IA antes de activarla (Fase D). Las fotos reales son sensibles y no
se versionan (`.gitignore` excluye `*.jpg`, `*.jpeg` y `*.png` de esta carpeta);
este README y los `*.esperado.json` si.

## Que reunir

Entre 30 y 50 fotos de distintos tipos: buena luz, sombra, inclinadas, con
tachones o enmendaduras y de corporaciones distintas (alcaldia, concejo,
gobernacion, asamblea...).

## Formato

Cada foto `acta-001.jpg` (o `.jpeg`, `.png`) lleva al lado `acta-001.esperado.json`:

```json
{
  "contexto": {
    "departamento": "Cundinamarca",
    "municipio": "Bogota D.C.",
    "zona": null,
    "puesto": "Colegio Nacional",
    "mesa": "001",
    "cargo": { "id": 1, "tipo": "alcaldia", "nombre": "Alcaldia de Bogota" },
    "candidatos": [
      { "candidate_id": 1, "numero_tarjeton": "01", "partido": "Partido Uno", "nombre": "Ana Restrepo" },
      { "candidate_id": 2, "numero_tarjeton": "02", "partido": "Partido Dos", "nombre": "Bruno Salas" }
    ]
  },
  "totales": {
    "sufragantes_e11": 400,
    "votos_urna": 400,
    "votos_incinerados": 0,
    "votos_blanco": 10,
    "votos_nulos": 30,
    "votos_no_marcados": 20
  },
  "resultados": { "1": 200, "2": 140 },
  "enmendaduras": false,
  "legibilidad": "buena"
}
```

- `contexto`: lo mismo que recibe el lector en produccion (mesa, puesto, cargo y
  la lista de candidatos con su `candidate_id`). Los ids pueden ser inventados:
  solo tienen que ser consistentes dentro del archivo.
- `totales` y `resultados`: los valores **correctos** segun el formulario. Un
  valor `null` (o ausente) significa "no evaluar esa casilla".
- `enmendaduras` y `legibilidad` son informativos.

## Como correr la evaluacion

```bash
# Ensayo sin costo: el lector "lee" exactamente el esperado.json (sirve para probar el script)
php scripts/evaluar-e14.php --simulado

# Lector real (cuesta dinero por foto; requiere ANTHROPIC_API_KEY en .env)
php scripts/evaluar-e14.php --confirmar-costo

# Comparar modelo o esfuerzo
php scripts/evaluar-e14.php --confirmar-costo --modelo=claude-sonnet-5-5 --esfuerzo=high

# Salida JSON y limite de fotos
php scripts/evaluar-e14.php --confirmar-costo --json --limite=5
```

## Banco de AJUSTE y banco de CONTROL

- `tests/fixtures/e14` (este directorio) es el banco de **AJUSTE**: con el se afinan
  el prompt, el preprocesado y las reglas de autoconsistencia (Fase D3).
- `tests/fixtures/e14-control` es el banco de **CONTROL**: 50 actas reales (25 de
  Gobernacion y 25 de Alcaldia), con doble transcripcion independiente de los valores
  esperados. **No se usa para ajustar el prompt ni las reglas**, solo para la medicion
  final antes de activar: `php scripts/evaluar-e14.php --confirmar-costo --directorio=tests/fixtures/e14-control`.
  Si se ajusta algo mirando sus resultados deja de ser control y hay que reunir otro.
  Sus fotos tampoco se versionan (solo los `*.esperado.json`).

## Iterar las reglas sin volver a pagar

```bash
# Una corrida real guardando la lectura cruda de cada foto (y la relectura, si hubo)
php scripts/evaluar-e14.php --confirmar-costo --guardar-lecturas=tmp/lecturas

# Re-evaluar con esas lecturas, sin llamar a la API (gratis): sirve para ajustar las reglas
php scripts/evaluar-e14.php --desde-lecturas=tmp/lecturas
```

Con `--desde-lecturas` la relectura usa `<foto>.relectura.json` si existe; si no, se
omite y el informe lo indica. `--sin-relectura` la desactiva siempre.

## Criterio para activar la lectura en produccion

- Precision por casilla legible de al menos **99 %** en la lectura cruda, y
- **cero** alertas CRITICAL falsas en el pipeline completo (lectura + dudosas +
  autoconsistencia + relectura) con el digitado correcto, y
- errores del testigo no detectados (perturbacion +1 en cada casilla) de a lo sumo
  **1 %**, medidos sobre las casillas que la IA leyo.

Que devuelva `null` es aceptable; que lea mal no lo es. El script reporta ademas
el porcentaje de casillas en `null` o dudosas, los errores del testigo no detectados
sobre todas las casillas, el costo (con los precios del proveedor configurado) y el
tiempo por acta. Con estos datos se decide el modelo y el esfuerzo. Mas detalle en la
seccion "Fase D3" de `docs/PLAN-TESTIGOS-PRECONTEO-IA.md`.

## Banco real: Gobernación de Arauca 2023 (50 actas)

Los archivos `gob-40-MUN-ZONA-PUESTO-MESA.esperado.json` son 50 actas E-14 reales de
Gobernación (elecciones territoriales del 29-oct-2023), escogidas por cuota de mesas
en los 7 municipios e incluyendo puestos rurales (zona 99). La foto es la copia de
**divulgación** (delegados), un escaneo a 1 bit como el que publica la Registraduría.

- Generar las fotos (no se versionan): descomprimir `e14.zip` en `datos/e14_2023/` y
  correr `php scripts/generar-banco-e14.php`.
- Valores esperados: transcripción de la copia de divulgación y de la de escrutinio
  (claveros), cada una por separado, más un consenso casilla por casilla. Si las copias
  no coinciden, la casilla queda en `null`. Las dos copias son el mismo papel
  autocopiante, así que el consenso confirma la legibilidad del escaneo, no una segunda
  escritura independiente. Se revisó a mano una muestra y coincidió exactamente.
- 8 copias (4 actas) traen errores aritméticos escritos por los propios jurados:
  la suma total no cuadra con las casillas, o el E-11 difiere de los votos en la urna.
  Se dejan tal como están escritos: sirven para probar que la plataforma levanta
  `SUMA_INVALIDA` con actas reales.
- Los `candidate_id` 1..10 corresponden al número de tarjetón. El partido no se anota
  (`null`).
- Costo estimado de la evaluación real: unos USD 0,70 en total con el modelo por defecto.
  `php scripts/evaluar-e14.php --confirmar-costo` (requiere clave configurada).

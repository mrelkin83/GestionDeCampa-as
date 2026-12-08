# Motor electoral: reparto de curules y resultado uninominal

Motor puro (sin BD ni E/S) para el tablero del Dia D. Es **auditable** (cada decision cita su regla y su fundamento)
y **reproducible** (misma entrada + misma version de reglas => mismo hash de resultado). Los sorteos NO se
realizan: se reportan.

## Las tres capas

| Capa | Archivo | Responsabilidad |
|---|---|---|
| 1. Interpretacion normativa | `app/Services/Electoral/ReglasElectorales.php` | Reglas VERSIONADAS (`CO-2026.12`): valor, estado y fundamento por clave. |
| 2. Calculo | `RepartoCurules.php`, `ResultadoUninominal.php`, `HuellaElectoral.php` | Aritmetica entera/fraccionaria exacta. Recibe las reglas por constructor (por defecto la vigente). No contiene operadores ni bases normativas hardcodeadas. Devuelve `traza` y `auditoria`. |
| 3. Validacion | `ValidadorMotorElectoral.php`, `tests/fixtures/electoral/*.json`, `scripts/validar-motor-electoral.php` | Corre casos de referencia y compara campo a campo. |

### Uso
```php
$motor = new RepartoCurules();                       // reglas vigentes
$res = $motor->calcular(['curules' => 7, 'votos_blanco' => 750, 'listas' => [...]]);
$res['listas'], $res['sorteos'], $res['traza'], $res['auditoria'];
(new ResultadoUninominal())->calcular(['candidatos' => [...], 'blanco' => 0, 'bogota' => false]);
```

### Traza (`traza`)
V, N, N_rep, base de calculo, cociente exacto (numerador/denominador + valor), umbral exacto con su comparacion,
comparacion por lista (`votos*100*base OP pct*V`), listas habilitadas, tabla de cocientes D'Hondt ordenada
(N_rep+3 primeras filas con lista, divisor, fraccion y estado firme/empatado/fuera), cifra, residuos (2 curules)
y desempates.

### Auditoria (`auditoria`)
`version_motor`, `version_reglas`, `fecha_vigencia_reglas`, `reglas_aplicadas` (clave -> valor, estado,
fundamento), `hash_entrada` y `hash_resultado` (SHA-256 del JSON canonico: claves ordenadas, el orden de las
listas se conserva; el hash del resultado se calcula sin su propio campo).

## Tabla de reglas (version CO-2026.12)

| Clave | Valor | Estado | Fundamento |
|---|---|---|---|
| votos_validos | listas + blanco (sin nulos ni no marcados) | confirmada | Codigo Electoral art. 137; Instructivo de escrutinios 2023, pp. 14-15 |
| umbral_general | 50 % del cociente, `>=` (mas de 2 curules) | operativa | CUE (Circular Unica Electoral), seccion umbral, ~p. 248: "obtengan o superen"; Constitucion art. 263 dice "superen" |
| umbral_dos_curules | 30 % del cociente, `>` estricto | literal_pendiente_juridica | Constitucion art. 263 inc. 3: "superen en votos el 30%"; la CUE lo transcribe igual |
| precision | aritmetica exacta; redondeo solo para mostrar | confirmada | Criterio tecnico |
| dos_curules | cociente electoral V/2, enteros + mayores residuos; una sola lista habilitada se lleva las 2 | confirmada | Constitucion art. 263; Consejo de Estado, Seccion Quinta (2015) y auto 2026-00316 |
| ninguna_supera_umbral | participan todas las listas | confirmada | Constitucion art. 263 inc. 4 |
| cifra_repartidora | D'Hondt (mas de 2 curules) | confirmada | Constitucion art. 263; Codigo Electoral art. 7 |
| curul_segundo_base | `restantes` (N-1) por defecto, o `total` (N) | supuesto | Constitucion art. 112; Ley 1909/2018 art. 25 |
| doble_marca_misma_lista | el voto va al logo | confirmada | CUE 24.1.1, p. 164 |
| orden_electos | preferente: votos del candidato; cerrada: orden de inscripcion | confirmada | Constitucion art. 263; Ley 1475/2011 |
| empates | sorteo (reportado, no ejecutado) | confirmada | Codigo Electoral art. 183 |
| blanco_repeticion | blanco > 50 % de los validos => repeticion | confirmada | Constitucion art. 258 par. 1 |
| bogota | 40 % (`>=`) y 10 puntos (`>=`), base votos validos | supuesto | Constitucion art. 323, AL 03/2019 |

Documentos oficiales: Constitucion Politica (Secretaria del Senado, secretariasenado.gov.co), Codigo Electoral
(Decreto 2241 de 1986), Circular Unica Electoral e Instructivo de escrutinios (Registraduria Nacional,
registraduria.gov.co), providencias del Consejo de Estado (consejodeestado.gov.co). Las paginas citadas deben
cotejarse contra la edicion vigente del documento.

Doble marca (g): los votos de un elector que marca dos o mas candidatos de la misma lista sin marcar el logo
llegan dentro de `votos_logo` del E-14; el motor no hace calculo extra.

## Nueva version de reglas

Sin tocar el calculo:
```php
$alt = ReglasElectorales::vigente()->conCambios('CO-2027.01', [
    'umbral_dos_curules' => ['comparacion' => '>='],   // arreglo parcial: se mezcla con el valor actual
    'curul_segundo_base' => 'total',
]);
$motor = new RepartoCurules($alt);
```
Las reglas cambiadas quedan en estado `supuesto` hasta que se documente su fundamento. Para fijarla como vigente,
edite `ReglasElectorales::vigente()` (version, fecha y fundamento) y agregue un caso en `tests/fixtures/electoral/`.
Un caso de reglas alternativas se declara con `"reglas": {"version": "...", "cambios": {...}}`.

## Validar contra un E-26 oficial

1. Cree `tests/fixtures/electoral/<id>.json`:
   `{"id", "fuente" (acta, corporacion, fecha), "tipo": "oficial", "motor": "corporacion", "entrada", "esperado"}`.
2. `entrada`: curules, votos por lista y candidato, blanco, nulos, no marcados. Si el E-26 no detalla todas las
   listas, modele las faltantes como "otras" para que V cuadre (indiquelo en `fuente`).
3. `esperado` (solo se comparan los campos presentes): `curules`, `cifra_repartidora`, `umbral`, `cociente`,
   `habilitadas`, `alcanza_umbral`, `sorteos`, `electos`, `candidatos_en_sorteo`, `repeticion_blanco`.
   Use cifras del acta oficial, no las que produce el motor.
4. `php scripts/validar-motor-electoral.php` (o `--json`; sale con 1 si algun caso falla) y `php tests/RepartoCurulesTest.php`.

## Pendientes de revision juridica

- **(b) umbral_dos_curules:** se aplica el literal `>` (art. 263 inc. 3). No hay texto operativo de "obtengan o superen"
  para 2 curules. Si la autoridad electoral lo interpreta como `>=`, cambie la regla (version nueva).
- **(f) curul_segundo_base:** no esta resuelto si cociente y umbral usan N-1 (`restantes`, por defecto) o N (`total`).
- **(j) bogota:** comparacion (`>=` o `>`) y base de los porcentajes (votos validos) son supuestos; verificar el texto del art. 323.
- **(a) diferencia textual del umbral general:** la CUE dice "obtengan o superen" (`>=`, operativa) y la Constitucion art. 263
  dice "superen". Se aplica el criterio operativo de la Registraduria.

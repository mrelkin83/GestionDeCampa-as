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

## Criterio para activar la lectura en produccion

- Precision por casilla legible de al menos **99 %**, y
- **cero** casos en que la IA lea un numero equivocado con seguridad.

Que devuelva `null` es aceptable; que lea mal no lo es. El script reporta ademas
el porcentaje de casillas en `null`, los falsos "coincide" (errores de
digitacion que la comparacion no detectaria), el costo y el tiempo por acta. Con
estos datos se decide el modelo y el esfuerzo.

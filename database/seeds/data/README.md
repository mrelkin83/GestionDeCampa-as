# Datos públicos de referencia

Datos abiertos del Gobierno de Colombia, descargados de datos.gov.co el 2026-12-07. No contienen datos personales.

| Archivo | Conjunto | Publicador | Contenido |
|---|---|---|---|
| `divipola_municipios_dane_2024.csv` | [gdxc-w37w](https://www.datos.gov.co/d/gdxc-w37w), "DIVIPOLA - Códigos municipios" | DANE, corte al 30/12/2024 | 1.122 municipios con código DANE de departamento (2) y municipio (5), tipo y coordenadas. Las coordenadas usan coma decimal. |
| `divipole_puestos_2023.csv` | [mv2e-prx5](https://www.datos.gov.co/d/mv2e-prx5), "Divipole Elecciones Territoriales 2023 con georreferenciación" | Registraduría Nacional | 12.922 puestos de votación con departamento, municipio, nombre, comuna, dirección y coordenadas. **No trae** códigos de puesto ni número de mesas. |

Uso:

- El primer archivo genera la semilla `../03_municipios_dane.sql` con `php scripts/generar-seed-municipios.php` (solo CLI; valida cada campo y la prueba `tests/SemillasDaneTest.php` comprueba que el SQL versionado es idéntico al generado).
- El segundo se carga con el perfil `divipole_2023` del importador DIVIPOL. Las mesas se completan con el perfil `mesas_por_puesto`.

Hay dos sistemas de códigos y no se deben mezclar. El DANE usa Antioquia=05 y 88=San Andrés. La Registraduría usa Antioquia=01 y 88=Consulados. La plataforma trabaja con códigos DANE.

## registraduria_mesas_arauca_2023.csv

Detalle por mesa del departamento de Arauca (675 mesas, 69 puestos, 7 municipios), extraído de las actas E-14 oficiales de divulgación de la Gobernación de Arauca, elecciones territoriales del 29 de octubre de 2023 (Registraduría Nacional del Estado Civil). Los nombres de puesto y los códigos salen del encabezado de cada acta. No contiene datos personales.

Columnas: `DEPARTAMENTO` ("40-ARAUCA"), `MUNICIPIO` ("001-ARAUCA"), `ZONA VOTACION` ("ZONA 01"), `PUESTO` ("01"), `NOMBRE PUESTO`, `MESA` ("MESA 001"). Códigos de la Registraduría.

| Registraduría | Municipio | DANE | Mesas |
|---|---|---|---|
| 001 | Arauca | 81001 | 252 |
| 005 | Tame | 81794 | 123 |
| 010 | Arauquita | 81065 | 121 |
| 015 | Cravo Norte | 81220 | 13 |
| 017 | Fortul | 81300 | 43 |
| 020 | Puerto Rondón | 81591 | 12 |
| 025 | Saravena | 81736 | 111 |

Notas:

- El nombre `CENTRO CULT Y DEPORTIVO SIMON` viene truncado así en el acta; se conserva tal cual para poder cruzarlo con la fuente.
- Los 69 nombres de puesto coinciden (normalizados) con los de Arauca en `divipole_puestos_2023.csv`.
- Cómo importarlo: subir el archivo en el importador DIVIPOL; el perfil `detalle_mesas` se detecta solo por los encabezados. Los municipios y el departamento deben existir (semilla DANE); el importador guarda su código de la Registraduría y crea zonas, puestos (código DANE + ZZ + PP, p. ej. `817940101`) y mesas (`001`...). Es idempotente.
- Si antes se cargó `divipole_puestos_2023.csv` (puestos con código sintético), este archivo reconcilia esos puestos por nombre y les pone el código real, conservando dirección y coordenadas.
- Prueba: `php tests/DivipolArauca2023Test.php`.

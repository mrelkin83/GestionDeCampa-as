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

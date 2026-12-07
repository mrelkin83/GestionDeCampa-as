# Pruebas

Las suites de `tests/` son de integracion: borran y recrean filas. Por eso
corren SIEMPRE contra una base de datos separada, `gestion_campanas_test`
(variable `DB_TEST_DATABASE`), nunca contra la base principal.

## Pasos

```
php scripts/preparar-bd-pruebas.php            # crea la base, esquema, migraciones y semillas
php scripts/preparar-bd-pruebas.php --recrear  # DROP + CREATE y vuelve a preparar
php tests/run.php                              # todas las suites
php tests/TestigosTest.php                     # una suite suelta
```

## Como funciona

- Cada suite incluye `tests/bootstrap.php` antes de `App::boot()`. Define
  `APP_TESTING`, y `App\Core\Env` redirige `DB_DATABASE`, `DB_HOST`,
  `DB_PORT`, `DB_USERNAME` y `DB_PASSWORD` a los `DB_TEST_*` (con respaldo en
  los `DB_*` normales). Tambien se lee `.env.testing` si existe.
- Salvaguarda: en modo pruebas, si el nombre efectivo de la base no termina
  en `_test`, el proceso aborta con codigo 1 antes de conectarse. El script
  de preparacion tiene la misma regla.
- Variables (ver `.env.example`): `DB_TEST_DATABASE`, `DB_TEST_HOST`,
  `DB_TEST_PORT`, `DB_TEST_USERNAME`, `DB_TEST_PASSWORD`.
- Las suites nuevas deben llevar `require __DIR__ . '/bootstrap.php';`
  justo antes de cargar el autoloader.
- El simulacro (`scripts/simulacro-dia-d.php`) NO usa este modo: ensaya el
  Dia D sobre la base principal.

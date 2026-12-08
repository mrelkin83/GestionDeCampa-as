# Call center, bajas y consentimiento en las comunicaciones

Versión: 2026-12-08. Cubre tres piezas que comparten una sola regla de consentimiento: el opt-out en todos los envíos,
el call center y las bajas por canal. Los textos de privacidad de este documento son **supuestos técnicos pendientes de
revisión jurídica**; no son asesoría legal ni citan artículos concretos.

## 1. Regla única de consentimiento

`ConsentimientoService::sqlMotivoExclusion($alias, $canal)` devuelve, para una persona y un canal, el motivo por el que
**no** se le puede contactar, o `NULL` si se puede. Es la única definición: la usan la selección de destinatarios, la
guarda final antes de enviar y la cola de llamadas.

| Motivo | Cuándo |
|---|---|
| `votante_inexistente` | El titular no existe o está borrado |
| `estado_no_contactable` | Fallecido o marcado como no contactable |
| `sin_autorizacion` | Nunca autorizó comunicaciones |
| `consentimiento_revocado` | Revocó la autorización general y no volvió a autorizar después |
| `baja_canal` | Se dio de baja de ese canal (SMS, WhatsApp, correo o llamada) |

Quien reautoriza después de revocar vuelve a ser contactable (se compara la fecha de la autorización con la de la revocación).

### Dónde se aplica (defensa en profundidad)

1. **Selección** (`ComunicacionService::audiencia`): el envío masivo solo crea mensajes para quien pasa la regla en el canal del envío.
2. **Guarda final** (`MensajeriaService::entregar`): justo antes de llamar al proveedor se vuelve a comprobar. Si alguien se dio de baja entre el encolado y el envío (cola, trabajador, reenvío de un fallido), el mensaje queda `fallido` con la razón y **no sale**. Un mensaje sin titular también se bloquea.
3. **Mensaje individual** (`POST /api/comunicacion/mensajes/individual`): responde 422 con el motivo.
4. **Cola de llamadas**: usa la misma regla con el canal `llamada`.

El resumen de cada envío informa cuántos se excluyeron y por qué (`excluidos_por_motivo`), tanto en la API como en la pantalla.

### Diagnóstico del punto de partida

Antes de este cambio el filtro del envío masivo ya excluía a quien no tenía `acepta_comunicaciones`. La fuga residual era
la ausencia de una guarda final (un mensaje encolado se enviaba aunque el titular se diera de baja mientras esperaba), de
bajas por canal (una baja de SMS apagaba todo, o nada) y de verificación del estado del titular (fallecido, borrado).

## 2. Bajas por canal

Tabla `bajas_comunicacion` (campaña, titular, canal, medio, palabra, usuario, fecha, `levantada_at`, `levantada_por`).
Registrar una baja es idempotente y queda en la auditoría (`comunicacion.baja`). Una baja de un canal **no** afecta a los otros.

### Palabras clave entrantes

Los webhooks de SMS (Twilio) y WhatsApp reconocen palabras de baja, sin tildes ni mayúsculas y sin puntuación. Por defecto:
`stop, baja, no, parar, cancelar, salir, detener, unsubscribe, no mas, darme de baja, dar de baja`. Se cambian con
`COMUNICACION_PALABRAS_BAJA` (separadas por comas). Solo cuenta el mensaje completo: «baja la calidad del servicio» no es una baja.

La baja por palabra revoca la autorización general con fecha y medio y registra la baja del canal. **No se envía una
respuesta automática de confirmación**: Twilio responde por su cuenta a STOP; para WhatsApp y SMS propios queda como
mejora cuando el proveedor lo soporte.

### Correos: enlace de baja

Cada correo lleva un pie con un enlace firmado (HMAC derivado de `APP_KEY`) a `/baja/{token}`. Un `GET` solo muestra la
confirmación (así un antivirus que abre el enlace no da de baja a nadie); la baja se aplica con el `POST`. El enlace
caduca según `COMUNICACION_ENLACE_BAJA_DIAS` (0 = no caduca). Si la plantilla incluye `{{enlace_baja}}` se usa ese lugar.
Sin `APP_KEY` no se genera el enlace: no se firma con una llave vacía. La ruta `/baja/{token}` es del núcleo y no se desactiva con `MODULOS_ACTIVOS`.

### Pantalla de bajas del CRM

`Votantes > Bajas de comunicación` (`/votantes/bajas`): filtros por canal (incluida la baja general), rango de fechas y búsqueda por nombre
o documento. No muestra teléfonos ni correos. Exportar CSV exige `crm.export` (queda auditado, sin teléfonos). Dejar sin efecto una baja
exige `comunicacion.send` y conserva la fila con fecha y usuario.

## 3. Call center

El sistema **no marca ni graba llamadas**: el operador llama desde su propio teléfono usando el enlace `tel:` y registra
el resultado. No hay integración de telefonía.

### Piezas

| Pieza | Descripción |
|---|---|
| Campañas de llamadas | Nombre, objetivo, segmento o filtros (municipio, puesto, líder, barrio, intención), guion, fechas y máximo de intentos. Estados: borrador, activa, pausada, finalizada |
| Guiones | Texto con `{nombre}`, `{apellido}`, `{nombre_completo}`, `{municipio}`, `{barrio}`, `{puesto}` y preguntas (una por línea, `pregunta : opción \| opción`) |
| Cola «Siguiente llamada» | Entrega **una** persona; no entrega otra hasta resolver la abierta |
| Resultados | contestó, no contestó, ocupado, número errado, buzón, volver a llamar, no volver a llamar |
| Supervisión | Cifras por campaña y por operador, y CSV |

### Reglas de la cola (`config/callcenter.php`)

- Solo entra quien pasa la regla de consentimiento en el canal `llamada`, tiene teléfono y acepta llamadas (`canales_preferidos` vacío o con «llamada»).
- Sin duplicados: se bloquea la fila de la persona (`SELECT ... FOR UPDATE`) y se vuelve a comprobar dentro de la transacción; dos operadores simultáneos no reciben a la misma persona.
- La asignación vence a los `CALLCENTER_ASIGNACION_MINUTOS` (15). Un vencimiento no cuenta como intento.
- Horario: `CALLCENTER_HORA_INICIO` a `CALLCENTER_HORA_FIN` (08:00 a 20:00, hora local). Fuera de horario no asigna.
- No contestó, ocupado y buzón se reintentan tras `CALLCENTER_ESPERA_REINTENTO_MIN` (120 min); el máximo de intentos resueltos es `CALLCENTER_MAX_INTENTOS` (3) o el de la campaña.
- «Volver a llamar» respeta su fecha; sin fecha usa `CALLCENTER_VOLVER_A_LLAMAR_MIN` (240 min) y tiene prioridad en la cola.
- Contestó, número errado y no volver a llamar cierran a la persona en esa campaña de llamadas.
- **«No volver a llamar» registra una baja del canal `llamada`**: la persona sale de todas las campañas de llamadas, y sigue pudiendo recibir SMS o correo mientras no se dé de baja de ellos.

### Pantalla del operador

Muestra solo lo mínimo: nombre, teléfono con enlace `tel:`, barrio, puesto y el guion ya resuelto. Puede actualizar transporte
y confirmación de puesto (si su rol tiene `movilizacion.marcar`). Cada resultado crea un contacto del tipo `llamada` en el
historial del CRM. Un operador no ve la llamada de otro. No hay listados ni exportaciones de teléfonos en masa.

### Permisos

| Permiso | Para qué | Roles por defecto |
|---|---|---|
| `callcenter.operar` | Mi cola, siguiente llamada, resultado | operador_call_center, admin_campana, coordinador |
| `callcenter.manage` | Campañas de llamadas, guiones, supervisión y su CSV | admin_campana, coordinador |

El CSV de supervisión incluye teléfonos **solo** si quien lo descarga tiene `crm.export`. Todas las rutas de escritura exigen token CSRF.

## 4. Límites de privacidad (pendientes de revisión jurídica)

- Las comunicaciones y las llamadas se hacen solo a quien autorizó el tratamiento; la baja se respeta de inmediato y por canal.
- Los datos mostrados al operador son los mínimos; las exportaciones de bajas y supervisión no incluyen teléfonos salvo permiso explícito.
- La intención de voto es un dato sensible: este módulo no la usa para decidir a quién llamar salvo que la campaña la ponga como filtro explícito.
- Los textos del pie de baja, de las pantallas y los plazos de conservación de las bajas deben validarlos los asesores jurídicos de la campaña antes del piloto.
- No se grabó ni almacena audio.

## 5. Reversión de la migración 180

Respaldar antes. La migración crea tablas y permisos y no modifica tablas existentes. Para revertir, en este orden:

```sql
DROP TABLE llamadas, campanas_llamadas, guiones_llamada, bajas_comunicacion;
DELETE FROM permissions WHERE name IN ('callcenter.operar', 'callcenter.manage');
DELETE FROM schema_migrations WHERE migracion = '2026_12_08_180_callcenter_bajas.sql';
```

Quitar además `callcenter.*` y `callcenter.operar` del JSON `permissions` de `admin_campana`, `coordinador` y `operador_call_center`
(Ajustes > Roles). Al borrar `bajas_comunicacion` se pierden las bajas por canal: las revocaciones generales (`votantes.acepta_comunicaciones`) se conservan,
pero las bajas solo de un canal dejarían de respetarse; no lo haga con envíos en curso.

## 6. Limitaciones conocidas

- Las campañas de llamadas no tienen planificador: pasan de borrador a activa (y a finalizada) a mano; las fechas de inicio y fin solo acotan cuándo entregan llamadas.
- No hay confirmación automática de baja por SMS o WhatsApp.
- `canales_preferidos` solo se aplica a las llamadas; los envíos masivos eligen el canal por la campaña de comunicación.
- El rol `operador_call_center` conserva `crm.view` y `crm.edit` además de `callcenter.operar` (decisión pendiente del equipo: quizá baste con ver).
- Con `MODULOS_ACTIVOS`, el dashboard puede seguir mostrando enlaces a módulos inactivos (llevan a una página 404).
- Probado con procesos reales en paralelo en MySQL 8; no medido con cientos de operadores.

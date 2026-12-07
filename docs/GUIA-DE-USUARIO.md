# Guía de Usuario - Sistema de Preconteo Electoral

## Introducción

Bienvenido al Sistema de Preconteo Electoral de Colombia.

**Versión:** 1.0.0  
**Última actualización:** Julio 2026

---

## Para Coordinadores (Web)

### Acceso al Sistema

1. Abra su navegador web
2. Ingrese a: https://app.tudominio.com
3. Inicie sesión con sus credenciales

### Dashboard Principal

El dashboard muestra en tiempo real:
- Resultados parciales
- Progreso de mesas
- Alertas del sistema
- Mapa de participación

### Validar Actas

1. Vaya a la sección "Actas"
2. Filtre por estado "REPORTADA"
3. Revise detalles del acta
4. Decida: Validar o Rechazar

### Alertas del Sistema

⚠️ Advertencias (Amarillo):
- Diferencia entre votantes y boletas
- Votos en blanco altos

🚨 Críticas (Rojo):
- Votos > Votantes
- Candidato con 100% de votos

---

## Para Testigos (PWA)

### Instalación

#### Opción 1: PWA (Recomendado)
1. Abra Chrome/Safari en su móvil
2. Vaya a: https://pwa.tudominio.com
3. Menú → "Agregar a pantalla de inicio"

#### Opción 2: APK Android
1. Descargue el APK
2. Instale la aplicación
3. Abra "Testigos Electorales"

### Primer Inicio de Sesión

⚠️ La primera vez DEBE tener conexión a internet

1. Abra la aplicación
2. Ingrese email y contraseña
3. Toque "Iniciar Sesión"
4. La app descargará datos necesarios

### Registrar un Acta

1. Toque "Registrar Acta"
2. Complete información de la mesa
3. Ingrese votos por candidato
4. Tome 2-3 fotos del acta
5. Toque "Guardar Acta"

### Sincronizar

Las actas se sincronizan automáticamente con internet.

Para sincronizar manualmente:
1. Vaya a "Pendientes"
2. Toque "Sincronizar Todo"

### Consejos para Fotos

✅ Haga esto:
- Buena iluminación
- Enfoque nítido
- Números legibles
- 2-3 fotos por acta

❌ Evite esto:
- Fotos borrosas
- Sombras sobre números
- Recortar el acta

---

## Protección de datos (Ley 1581)

Desde esta versión el sistema aplica el mínimo legal de la Ley 1581 de 2012:

- **Solo se escribe a quien autorizó.** Los envíos masivos e individuales (SMS, WhatsApp y correo) excluyen a los votantes que no han autorizado recibir comunicaciones. Un votante nuevo queda *sin autorización* hasta que se registre. Al lanzar un envío, el sistema indica cuántos votantes quedaron fuera por este motivo.
- **Registrar la autorización.** En la ficha del votante, marque "El titular autorizó recibir comunicaciones" y elija el **medio** (formulario web, verbal registrado, WhatsApp, evento, etc.). El sistema guarda la fecha y el medio. Sin medio no se puede guardar la autorización.
- **Bajas.** Si el titular responde STOP, BAJA o NO por WhatsApp o SMS, o marca un correo como no deseado, se le da de baja automáticamente: se guardan la fecha y el medio de la revocación y no recibe más mensajes. También puede desmarcar la autorización a mano.
- **Intención de voto = dato sensible.** La opinión política solo se guarda si el titular dio su autorización explícita para datos sensibles (casilla "datos sensibles"). Sin ella, el campo aparece deshabilitado en el formulario (y la API responde 422). Marque la autorización, guarde y luego registre la intención. "Sin definir" no requiere autorización.
- **Exportaciones.** Exportar votantes requiere el permiso `crm.votantes.export` y cada exportación queda en la auditoría (quién, cuándo, filtros y cantidad, sin datos personales).
- **Datos anteriores.** Los registros existentes no se borran ni se modifican. Quienes ya tenían la comunicación activa conservan su estado, pero sin fecha ni medio de consentimiento; conviene regularizarlos editando su ficha.

## Preguntas Frecuentes

**¿El sistema es seguro?**
Sí. Usa encriptación SSL/TLS y autenticación JWT.

**¿Funciona sin internet?**
La PWA de testigos sí. El dashboard web requiere conexión.

**¿Puedo usar mi propio celular?**
Sí, instale la PWA o el APK en cualquier dispositivo Android.

**¿Cuántas fotos puedo tomar?**
Máximo 5 fotos por acta.

---

## Soporte Técnico

**Email:** soporte@plataformaelectoral.com

**Día de elecciones:** 24 horas

---

## Checklist Día de Elecciones

### Antes de Salir
- [ ] Celular cargado al 100%
- [ ] App instalada
- [ ] Inicié sesión con internet
- [ ] Tengo número de mesa asignada

### En la Mesa
- [ ] Tomo fotos claras
- [ ] Digité votos correctamente
- [ ] Guardé el acta

### Después
- [ ] Me conecté a internet
- [ ] Verifiqué sincronización

---

© 2027 Plataforma Electoral Colombia

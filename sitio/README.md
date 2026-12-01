# TAYTA: avance de la aplicación web (MVP05.1)

Esta rama conserva el prototipo original y añade en `sitio/public_html/` una copia de avance de la aplicación PHP que se aloja en Alwaysdata. No modifica ni despliega el sitio publicado.

- Catálogo de talleres, cuentas, perfiles docentes, reservas y panel administrativo.
- Inicio de sesión con Google, configuración de planes docentes y flujo de solicitudes y comprobantes.
- Manejo de cupos y conciliación de solicitudes tardías: confirmación si queda cupo o registro de devolución desde la solicitud.
- Las migraciones de estructura e importes base están en `sitio/migraciones/`. Requieren el esquema inicial de TAYTA; no son un respaldo de la base de datos.

**Alcance:** esta copia parte del MVP05.1 probado y del paquete de cambios disponible localmente; no es un espejo de producción. No incluye las últimas correcciones de textos y enlaces de Gmail realizadas directamente en Alwaysdata. No se incluyen datos de usuarios, comprobantes, sesiones ni configuración privada. El correo de comprobantes en esta copia es un marcador sin buzón y no se deben efectuar pagos reales.

**Sitio publicado:** https://tayta.alwaysdata.net/

Se omitió el GIF de la página de estacionamiento del hosting, que la aplicación no utiliza.

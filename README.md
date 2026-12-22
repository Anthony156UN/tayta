# TAYTA — La experiencia se comparte

Plataforma académica PHP y MariaDB para conectar docentes y alumnos. Sitio actual: https://tayta.alwaysdata.net/.

## Estructura
- `app/Controllers`: controladores de navegación, clases, solicitudes y administración.
- `app/Services`: autenticación, catálogo, asistencia, planes, valoraciones y persistencia.
- `app/Views`: vistas de acceso, diseño y anuncios.
- `public/`: punto de entrada y recursos visuales, CSS y JavaScript.
- `database/`: esquema SQL sin registros y migración aditiva de precio de referencia.

## Alcance de esta copia
Código recuperado y revisado para el informe académico, con las correcciones de precio de referencia y comprobantes del 21/12/2026. Se excluyen secretos, datos personales, comprobantes y QR privado. El archivo `app/Controllers/ExpoAccess.php` no estaba disponible en la copia recuperada; por ello no es un respaldo completo listo para desplegar ni se afirma equivalencia íntegra con el servidor. No se modificó Alwaysdata ni su base activa. Los cobros reales permanecen desactivados.

## Configuración
Usar PHP 8.5 con PDO MySQL, MariaDB y raíz web `public/`. Copiar `.env.example` a `.env` solo en un entorno autorizado, configurar secretos privados fuera de Git y obtener el controlador faltante antes de ejecutar la instalación. Los datos de la instalación real no forman parte del repositorio.
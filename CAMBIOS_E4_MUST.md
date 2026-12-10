# E4 · Requisitos Must completados (09-12-2026)

Este paquete trae el código de los requisitos Must que faltaban. Está construido **sobre el PR #5 de Pablo (Argon2id)**, ya integrado: los conflictos con `AuthController`, `CajaController` y `.env.example` ya están resueltos.

**Pruebas:** 164 pasan (691 assertions). Antes eran 115. Se corrieron en SQLite (igual que el CI) y en **MariaDB 10.11** (igual que XAMPP).

## Cómo aplicarlo

1. En tu copia del repo, en la rama `main` actualizada (`git pull`), descomprime este zip **en la raíz del repo** y acepta reemplazar los archivos.
2. Si el PR #5 de Argon2id no está mergeado, igual funciona: el zip trae sus archivos.
3. Dentro de `pos-prototipo`:
   - Agrega al `.env` las líneas nuevas de `.env.example`: `POS_MFA_OBLIGATORIO`, `MAIL_*` y `HASH_DRIVER`.
   - Ejecuta `php artisan config:clear`.
   - Ejecuta `2_preparar_xampp.bat` (o `php artisan migrate:fresh --seed`). Es obligatorio, porque las claves pasan de bcrypt a Argon2id y hay columnas nuevas.
   - Corre `php artisan test`: deben pasar las 164.
4. Haz el commit y el push. El CI debe quedar en verde.
5. Para el informe, saca la cobertura nueva desde el CI.

## Qué se agregó, por requisito

| Requisito | Qué hace | Dónde |
|---|---|---|
| RF-2.1 Alta de negocio | `/registro`: negocio + dueña, aceptación de términos (fecha y versión), plan inicial (3 sedes, 8 usuarios) y correo de activación con enlace firmado de 48 h. Sin activar no entra al panel. | `RegistroController`, `views/registro`, `Mail/ActivacionCuenta` |
| RF-2.2 Sedes | Panel > Sedes: crear, editar, desactivar y reactivar. Respeta el límite del plan (la cuarta sede se rechaza). Una sede con caja abierta no se desactiva. Una sede desactivada sale del login del POS. | `SedeController` |
| RF-2.3 Usuarios | Panel > Usuarios: crear con rol y sedes (cajeras), editar, cambiar clave, desactivar (cierra sus sesiones del POS) y reactivar. Respeta el límite del plan. La dueña no se desactiva a sí misma. | `UsuarioController` |
| RF-3.1–3.3 Catálogo | Panel > Productos: alta con SKU y código únicos por negocio (el error dice cuál producto existe), precio > 0 en pesos enteros, stock 0 en todas las sedes. Edición: el costo solo lo ve y cambia la dueña. Desactivar o reactivar: no se borra y deja de venderse. | `ProductoController` |
| RF-13 Auditoría | Tabla `auditoria` de solo agregado. Registra login (ok, fallido, bloqueado), MFA, apertura y cierre de caja, cambio de cajera, venta, ajuste de stock, stock mínimo, CRUD de productos, sedes y usuarios, registro y activación de negocio, configuración y exportación. Panel > Auditoría (solo la dueña, filtrable). | `Support/Auditoria`, `AuditoriaController` |
| RF-1 MFA | TOTP (RFC 6238), compatible con Google y Microsoft Authenticator. Implementación propia, sin dependencias, probada con los vectores de la RFC. Panel > Seguridad para activarlo. El login del panel y del POS piden el código a la dueña. El secreto se guarda cifrado. | `Support/Totp`, `SeguridadController` |
| RF-1 Bloqueo | 5 intentos fallidos = 15 minutos de bloqueo, en el panel, el POS, el cambio de cajera y el código MFA. Queda en la auditoría. | `config/pos.php` |
| RF-6 Alerta de descuadre | Si \|descuadre\| > umbral (CLP 500 por defecto, configurable en Panel > Configuración), se envía un correo a la dueña y a los encargados al cerrar la caja. La cajera no lo recibe. | `Mail/AlertaDescuadre` |
| RF-10 CSV | Botón "Exportar CSV" en Ventas: una fila por venta con el desglose por medio de pago. Formato UTF-8 con «;», que Excel en español abre directo. | `ReporteController` |
| RF-4 Stock mínimo | Mínimo por producto y sede (columna "Mínimo" en Inventario). La alerta y el filtro usan ese mínimo en vez de un 5 fijo. | `InventarioController` |
| RNF-S-1 Argon2id | PR #5 de Pablo, integrado. | `config/hashing.php` |

**Rutas nuevas:** `/registro`, `/admin/productos`, `/admin/sedes`, `/admin/usuarios`, `/admin/auditoria`, `/admin/configuracion`, `/admin/seguridad`, `/admin/reportes/ventas.csv` y `/admin/login/codigo`.

**Pruebas nuevas:**
- `CatalogoPanelTest`
- `SedesUsuariosPanelTest`
- `RegistroYSeguridadTest`
- `AuditoriaYAlertasTest`
- `Unit/TotpTest`

También se corrigió `VentaServiceTest::test_si_una_linea_falla…`, que en MariaDB fallaba porque comparaba un id con un nombre.

## Para la demo

- **MFA obligatorio:** con `POS_MFA_OBLIGATORIO=true`, la dueña debe activar la verificación en dos pasos la primera vez que entra al panel. Háganlo **antes** de la defensa, con el teléfono de quien hará la demo. Ojo: `2_preparar_xampp.bat` reinicia la base y borra el MFA, así que después de reiniciar hay que activarlo de nuevo. Si prefieren no arriesgar, pongan `POS_MFA_OBLIGATORIO=false` en el `.env` y muestren la activación como un paso más de la demo.
- **Correos:** en XAMPP no salen a internet. Quedan escritos en `pos-prototipo/storage/logs/laravel.log`, donde se puede mostrar el correo de activación o la alerta de descuadre.
- **Flujo sugerido para mostrar los Must nuevos:**
  1. Registrar un negocio.
  2. Abrir el enlace de activación desde el log.
  3. Crear una sede y una cajera.
  4. Crear un producto.
  5. Cargar stock en Inventario.
  6. Vender en el POS.
  7. Cerrar la caja con descuadre.
  8. Ver la alerta en el log y el evento en Auditoría.

## Lo que sigue fuera (declarar en el informe)

- RF-7 Devoluciones, RF-8 Transferencias, RF-9 CSV de carga, RF-11 Offline, RF-12 Planes y cobro, RF-14 Exportar o eliminar datos, RF-15 Boleta.
- El despliegue en VPS.
- Los límites del plan son fijos por negocio. No hay cambio de plan ni cobro, porque eso es RF-12.

# Libro de préstamos — Guía de instalación

Aplicación web en PHP y MySQL para llevar el registro de préstamos: clientes, cuotas, vencimientos, intereses y abonos.

## 1. Qué incluye

| Archivo | Para qué sirve |
|---|---|
| `index.php` | La aplicación completa (pantallas, login, lógica). Es el único archivo que se sube al servidor, junto con `generar-hash.php` de forma temporal. |
| `schema.sql` | Crea las tablas en una base de datos vacía. Es la instalación nueva. |
| `generar-hash.php` | Herramienta temporal para generar el hash de tu contraseña. **Se borra después de usarla.** |
| `migracion.sql`, `migracion2.sql` | Solo para actualizar instalaciones antiguas. Si instalas desde cero **no los necesitas** y no los subas al servidor. |

## 2. Requisitos

- **PHP 8.1 o superior** con las extensiones `pdo_mysql` y `mbstring` (vienen activas en casi todos los hostings).
- **MySQL 5.7 o superior**, o MariaDB 10.3 o superior.
- Un dominio o subdominio con **HTTPS** (recomendado, ver sección 7).

En cPanel puedes revisar y cambiar la versión de PHP en **Seleccionar versión de PHP** o **MultiPHP Manager**.

## 3. Instalación paso a paso (cPanel)

### Paso 1. Crear la base de datos
1. En cPanel abre **Bases de datos MySQL**.
2. En **Crear nueva base de datos** escribe un nombre (por ejemplo `cobros`) y créala. El hosting le agregará un prefijo, como `usuario_cobros`.
3. En **Agregar nuevo usuario** crea un usuario y una contraseña segura. Anótalos.
4. En **Agregar usuario a la base de datos** elige el usuario y la base, y concede **Todos los privilegios**.

Anota estos cuatro datos, los necesitarás en el paso 4:
- Nombre completo de la base (con prefijo)
- Nombre completo del usuario (con prefijo)
- Contraseña del usuario
- Servidor, que casi siempre es `localhost`

### Paso 2. Crear las tablas
1. Abre **phpMyAdmin** desde cPanel.
2. En el panel izquierdo **haz clic en tu base de datos** para seleccionarla.
3. Ve a la pestaña **Importar**, elige el archivo `schema.sql` y pulsa **Continuar**.
   - Alternativa: pestaña **SQL**, pega el contenido de `schema.sql` y pulsa **Continuar**.
4. Deben aparecer 4 tablas: `clientes`, `prestamos`, `cuotas` y `pagos`.

### Paso 3. Generar el hash de tu contraseña
1. Sube `generar-hash.php` a la carpeta de la aplicación (ver paso 5).
2. Ábrelo en el navegador: `https://tudominio.com/cobros/generar-hash.php`.
3. Escribe la contraseña que usarás para entrar, pulsa **Generar** y copia el texto largo que aparece (empieza con `$2y$`).
4. **Borra `generar-hash.php` del servidor** apenas lo copies.

Si tienes acceso a una terminal con PHP, también sirve este comando:
`php -r "echo password_hash('tu_clave', PASSWORD_DEFAULT);"`

### Paso 4. Configurar `index.php`
Abre `index.php` con un editor de texto y cambia estos valores al inicio del archivo:

```php
const DB_HOST = 'localhost';
const DB_NAME = 'usuario_cobros';     // nombre completo de la base, con prefijo
const DB_USER = 'usuario_admin';      // nombre completo del usuario, con prefijo
const DB_PASS = 'tu_contraseña_mysql';

const ADMIN_USER = 'admin';           // el usuario con el que entrarás a la app
const ADMIN_HASH = '$2y$10$....';     // el hash del paso 3, entre comillas simples
```

Cuida que cada valor quede entre comillas simples y que la línea termine en `;`.

### Paso 5. Subir los archivos
1. En cPanel abre el **Administrador de archivos** y entra a `public_html`.
2. Crea una carpeta, por ejemplo `cobros`.
3. Sube `index.php` (y `generar-hash.php` si todavía lo necesitas) a esa carpeta.
4. Abre `https://tudominio.com/cobros/` en el navegador. Debe aparecer la pantalla de acceso.

Los archivos `.sql` **no se suben** a `public_html`: son solo para phpMyAdmin.

## 4. Primer uso

1. Entra con el usuario y la contraseña que configuraste.
2. Pestaña **Clientes** → **+ Nuevo cliente**: guarda nombre, teléfono, documento y dirección.
3. Pestaña **Nuevo préstamo**: elige el cliente, el monto, el interés por período, el número de cuotas, la frecuencia y la fecha del primer vencimiento.
4. Revisa el resultado en la ficha del cliente: ahí está el calendario completo de cuotas.

## 5. Guía rápida de las pantallas

- **Resumen:** totales (prestado, intereses, cobrado, por cobrar, cuotas vencidas) y la lista de préstamos, con los atrasados primero.
- **Vencimientos:** cuotas vencidas, de los próximos 7 días o de los próximos 30 días, con teléfono del cliente y botones de pago.
- **Clientes:** lista con buscador. Cada cliente tiene su ficha con todos sus préstamos.
- **Nuevo préstamo:** formulario para registrar un préstamo.

**Tipos de interés**
- *Cuota fija (sobre saldo):* la cuota es igual en cada período y el interés se calcula sobre lo que queda por pagar.
- *Interés simple (sobre monto inicial):* el interés de cada cuota es el mismo, calculado sobre el monto original.

**Pagos**
- **Abonar:** registra un pago parcial de una cuota. La cuota se marca como pagada cuando lo abonado alcanza su valor.
- **Pagar saldo:** paga lo que falta de esa cuota.
- **Registrar pago de la siguiente cuota:** paga lo que falta de la primera cuota pendiente del préstamo.
- **Anular pagos:** borra los abonos de una cuota y la deja pendiente.

**Exportar a Excel (CSV)**
- Desde la ficha del cliente: sus cuotas o sus pagos.
- Desde el Resumen: todas las cuotas o todos los pagos.
- El archivo usa `;` como separador, así que Excel en español lo abre en columnas. Si ves los acentos mal, usa **Datos → Obtener datos → Desde texto/CSV** y elige codificación UTF-8.

## 6. Actualizar una instalación antigua

Haz siempre un **respaldo** antes (phpMyAdmin → Exportar → SQL).

- Si venías de la primera versión (sin tabla `clientes`): ejecuta `migracion.sql` y luego `migracion2.sql`.
- Si ya tenías clientes pero no abonos: ejecuta solo `migracion2.sql`.
- En ambos casos quita antes la línea `USE prestamos;` si tu base tiene otro nombre, y ejecútalo con tu base seleccionada.
- Luego reemplaza `index.php` y vuelve a poner tus datos de la sección 3, paso 4.

Si no te importa perder los datos, es más simple borrar las tablas y reinstalar con `schema.sql`.

## 7. Seguridad (importante)

1. **Borra `generar-hash.php`** del servidor.
2. **Activa HTTPS.** En cPanel, **SSL/TLS Status** → ejecutar **AutoSSL**. Sin HTTPS, la contraseña viaja sin cifrar.
3. Usa una contraseña larga y distinta a la de otros servicios.
4. Tras 5 intentos fallidos el acceso se bloquea por 5 minutos (en esa sesión del navegador).
5. **No compartas** `index.php` con tus datos reales dentro.
6. Programa **respaldos** de la base de datos en cPanel (**Respaldo** o **Backup Wizard**) y descarga uno de vez en cuando.
7. Opcional: para impedir que alguien descargue archivos `.sql` si los dejas en la carpeta, crea un archivo `.htaccess` con:
   ```
   <FilesMatch "\.(sql|md)$">
     Require all denied
   </FilesMatch>
   ```

## 8. Solución de problemas

Si aparece una página en blanco o un error 500, revisa el registro de errores: en cPanel, **Errores**, o el archivo `error_log` dentro de la carpeta de la app.

| Mensaje o síntoma | Causa probable y solución |
|---|---|
| `Access denied for user` | Usuario o contraseña de MySQL incorrectos en `index.php`, o el usuario no fue agregado a la base con privilegios. |
| `Unknown database` | `DB_NAME` está mal escrito. Recuerda incluir el prefijo que agrega el hosting. |
| `Table '...' doesn't exist` | No se importó `schema.sql`, o se importó en otra base. Selecciona tu base y vuelve a importarlo. |
| `Unknown column 'c.abonado'` | La base viene de una versión antigua. Ejecuta `migracion2.sql`, o reinstala con `schema.sql`. |
| `Reference 'proximo' not supported` | Estás usando una versión antigua de `index.php`. Reemplázalo por el más reciente. |
| Error de sintaxis al iniciar (`never`, `match`) | PHP es anterior a 8.1. Súbelo a 8.1 o superior en el selector de versión de PHP de cPanel. |
| No me deja entrar | Revisa `ADMIN_USER` y `ADMIN_HASH` (el hash completo, entre comillas simples, sin espacios). Mientras `ADMIN_HASH` siga como `PEGA_AQUI_EL_HASH`, nadie puede entrar. |
| `Demasiados intentos` | Espera 5 minutos o cierra y abre el navegador. |
| `Token inválido` | La sesión expiró. Recarga la página e inténtalo de nuevo. |
| El estado "vencida" parece desfasado un día | La fecha la determina la zona horaria del servidor. Pide a tu hosting que la configure a tu país. |

## 9. Respaldo y restauración

- **Respaldar:** phpMyAdmin → tu base → **Exportar** → método Rápido → formato SQL → **Exportar**. Guarda el archivo en un lugar seguro.
- **Restaurar:** phpMyAdmin → tu base → **Importar** → elige el archivo `.sql` del respaldo. Si la base ya tiene tablas, bórralas antes (pestaña **Estructura** → seleccionar todas → **Eliminar**).

## 10. Limitaciones conocidas

- Hay un solo usuario de acceso.
- No calcula mora ni recargos por atraso.
- No envía recordatorios automáticos.
- Los montos se muestran en pesos chilenos (CLP), sin decimales.

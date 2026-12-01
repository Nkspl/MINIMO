# MINIMO

Aplicación PHP para identificar repuestos, consultar existencias por ubicación y registrar movimientos de bodega. La base de referencia es MariaDB 10.4 o posterior. Requiere PHP 8.2 o posterior con MySQLi, mysqlnd, mbstring y fileinfo. Activa ZIP para recibir documentos DOCX.

## Plan de implantación

| Paso | Cambio | Cómo aceptarlo |
| --- | --- | --- |
| 1 | Instalar o actualizar tablas, roles y permisos. Crear un administrador y al menos un grupo operativo. | Ejecutar el esquema dos veces y comprobar que se conservan los usuarios y grupos. |
| 2 | Configurar una cuenta de base con privilegios de datos. Restringir cada módulo en el servidor. | Iniciar sesión como usuario estándar y verificar que solo abre los módulos asignados. |
| 3 | Consultar todas las ubicaciones de un repuesto y registrar movimientos. | Ingresar cuatro unidades en una bodega y seis en otra. La ficha debe mostrar diez y conservar el total al trasladarlas. |
| 4 | Usar la misma validación de adjuntos en altas y ediciones. Resolver coincidencias parciales y estados vacíos. | Crear una ficha con imagen y PDF, editarla, buscar dos piezas similares y seleccionar una. |
| 5 | Ejecutar las pruebas en una base temporal antes de habilitar la versión para los operadores. | Verificar también el filtro de diferencia cero, el rechazo de stock insuficiente y la revocación de permisos en una sesión abierta. |

## Instalación y actualización con XAMPP en Windows

1. Para actualizar una instalación existente, respalda la base y la carpeta `uploads`. Prueba la actualización sobre una copia. Desde la raíz del proyecto, con una cuenta de instalación autorizada, ejecuta:

   ```powershell
   Get-Content -Raw -Encoding utf8 schema.sql | & C:\xampp\mysql\bin\mysql.exe --default-character-set=utf8mb4 -u root -p
   ```

   En PowerShell antiguo configura primero `$OutputEncoding = [System.Text.UTF8Encoding]::new($false)`. El esquema instala `minimoo_db`, incorpora el rol estándar a usuarios anteriores sin rol y conserva las existencias y permisos existentes. Los saldos anteriores son el punto de partida del historial. Los permisos nuevos se asignan explícitamente.

2. Crea una cuenta de aplicación con clave propia en MariaDB. Concédele únicamente `SELECT, INSERT, UPDATE, DELETE` sobre `minimoo_db.*`. Configura su host de acuerdo con la conexión. Mantén la cuenta de instalación separada. Si la credencial de base de la versión anterior se utilizó en otro entorno, cámbiala allí después de actualizar los servicios que dependen de ella.

3. Define la conexión en el entorno del proceso PHP. Para una sesión local en PowerShell:

   ```powershell
   $env:MINIMO_DB_HOST = '127.0.0.1'
   $env:MINIMO_DB_PORT = '3306'
   $env:MINIMO_DB_NAME = 'minimoo_db'
   $env:MINIMO_DB_USER = 'minimo_app'
   $env:MINIMO_DB_PASSWORD = [System.Net.NetworkCredential]::new('', (Read-Host 'Clave de base de datos' -AsSecureString)).Password
   ```

4. Habilita el administrador inicial y registra los grupos con sus códigos reales. Sustituye los datos de ejemplo. En una actualización puedes habilitar un usuario existente indicando su RUT y clave actual. Para una cuenta nueva usa al menos doce caracteres.

   ```powershell
   $env:MINIMO_ADMIN_PASSWORD = [System.Net.NetworkCredential]::new('', (Read-Host 'Clave del administrador' -AsSecureString)).Password
   php bin/inicializar.php admin 12.345.678-5 Nombre Apellido
   Remove-Item Env:MINIMO_ADMIN_PASSWORD
   php bin/inicializar.php grupo 10 "Filtros"
   ```

5. Inicia el servidor local desde la raíz y abre [MINIMO local](http://127.0.0.1:8080).

   ```powershell
   php -d upload_max_filesize=32M -d post_max_size=96M -S 127.0.0.1:8080 router.php
   ```

   Para Apache, configura las mismas variables para el proceso que atiende PHP, usa HTTPS y habilita las reglas del archivo `.htaccess` (autorización, Options y FileInfo con mod_alias). La carpeta `uploads` debe permitir escritura al proceso PHP. El acceso a los adjuntos se realiza mediante `adjunto.php`. Verifica que el servidor deniegue las rutas directas a `uploads`, `.git`, `includes`, `bin` y `tests` antes de publicar. Si hay adjuntos históricos, restáuralos junto con su base.

## Uso en bodega

- **Inventario** combina los filtros ingresados. Si hay varias coincidencias permite elegir un repuesto. El total suma todas sus ubicaciones y cada fila conserva su cantidad, costo promedio y costo de última compra.
- **Movimientos de stock** busca por código exacto. Una entrada requiere cantidad, costo unitario y destino. Una salida consume saldo de una ubicación. Un traslado identifica ambos extremos y conserva las unidades del repuesto. Un ajuste aplica una diferencia entera con signo a la ubicación indicada. Cada operación exige motivo y guarda responsable y fecha.
- El costo promedio de destino se pondera por unidades y se redondea a dos decimales por ubicación. Un traslado usa el promedio del origen y conserva el costo de última compra del destino. Un ajuste mantiene el costo promedio. Los saldos importados previamente no generan movimientos retroactivos.
- **Catálogo** admite hasta cinco imágenes por repuesto, documentos PDF, DOC o DOCX y un video MP4 con duración verificable de hasta dos minutos. Cada imagen o documento admite hasta 8 MiB y el video hasta 32 MiB. Ajusta los límites de PHP al tamaño total de la petición. Un adjunto inválido cancela la operación completa.
- **Configuración de usuarios** permite asignar módulos a las cuentas estándar. El administrador tiene acceso a todos. Los cambios de permisos se aplican en la siguiente petición de una sesión abierta.

## Pruebas de aceptación

Con Python 3.9 o posterior, PHP en PATH y MariaDB de XAMPP para Windows:

```powershell
python tests/aceptacion.py
```

La prueba crea su propia instancia de MariaDB en un puerto local libre, usa una cuenta de aplicación con permisos de datos y prueba la interfaz por HTTP. Al finalizar detiene los procesos y elimina sus datos temporales. Para otra instalación de MariaDB, define `MINIMO_TEST_MARIADB` con su directorio raíz. Para incluir los casos con videos reales de 1 y 121 segundos, define `MINIMO_TEST_FFMPEG` con la ruta al ejecutable de FFmpeg.

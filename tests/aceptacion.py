"""Pruebas HTTP sobre una copia temporal de MINIMO y una instancia propia de MariaDB/XAMPP."""
import base64
import http.cookiejar
import io
import json
import os
import re
import secrets
import shutil
import socket
import subprocess
import tempfile
import time
import zipfile
from concurrent.futures import ThreadPoolExecutor
from contextlib import ExitStack
from html import unescape
from pathlib import Path
from urllib import error, parse, request

ROOT = Path(__file__).resolve().parents[1]
MYSQL = Path(os.environ.get("MINIMO_TEST_MARIADB", "C:/xampp/mysql"))
BIN = MYSQL / "bin"
PHP = shutil.which("php")
HIDDEN = {"creationflags": getattr(subprocess, "CREATE_NO_WINDOW", 0)}
PNG = base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jqiwAAAAASUVORK5CYII=")


def puerto():
    with socket.socket() as s:
        s.bind(("127.0.0.1", 0))
        return s.getsockname()[1]


def detener(proc):
    if proc.poll() is None:
        proc.terminate()
        proc.wait(timeout=15)


class Navegador:
    def __init__(self, base):
        self.base = base
        self.opener = request.build_opener(request.ProxyHandler({}), request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

    def abrir(self, ruta, campos=None, archivos=(), status=200, binario=False):
        headers = {}
        data = None
        if archivos:
            borde = secrets.token_hex(16)
            partes = []
            for k, v in campos.items():
                partes.append(f'--{borde}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode())
            for k, name, mime, body in archivos:
                partes.extend([f'--{borde}\r\nContent-Disposition: form-data; name="{k}"; filename="{name}"\r\nContent-Type: {mime}\r\n\r\n'.encode(), body, b'\r\n'])
            data = b''.join([*partes, f'--{borde}--\r\n'.encode()])
            headers["Content-Type"] = f"multipart/form-data; boundary={borde}"
        elif campos is not None:
            data = parse.urlencode(campos).encode()
        try:
            respuesta = self.opener.open(request.Request(self.base+ruta, data=data, headers=headers), timeout=12)
        except error.HTTPError as exc:
            respuesta = exc
        with respuesta:
            assert respuesta.status == status, (ruta, respuesta.status, status)
            body = respuesta.read()
            return body if binario else body.decode("utf-8")

    def ingresar(self, rut, clave):
        pagina = self.abrir("index.php", {"rut": rut, "clave": clave})
        assert "Bienvenido" in pagina, "Login rechazado"


def campo(pagina, nombre):
    return unescape(re.search(fr'name="{nombre}" value="([^"]*)"', pagina)[1])


def probar(web, sql, clave, appenv, doc, tmp):
    admin = Navegador(web)
    assert "Iniciar Sesión" in admin.abrir("inventario.php")
    assert "RUT o clave inválidos" in admin.abrir("index.php", {"rut":"12345678-5","clave":"incorrecta"})
    admin.ingresar("12345678-5", clave)
    admin.ingresar("12.345.678-5", clave)
    csrf = campo(admin.abrir("crear_codigo.php"), "csrf")
    datos = dict(parte="QA-10", descripcion="Filtro d'aire", codigo_oem="OEM-1", grupo_codigo=10,
                 rotativo="N", kit="N", condicion_habil="S", estado="ACTIVE", csrf=csrf)
    pdf = b"%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF"
    adjuntos = [("imagenes[]","foto.png","image/png",PNG), ("documentos[]","manual.pdf","application/pdf",pdf)]
    assert "Código creado exitosamente" in admin.abrir("crear_codigo.php", datos, adjuntos)
    assert "Ese código de parte ya existe." in admin.abrir("crear_codigo.php", datos)
    assert sql("SELECT descripcion FROM maestro_inventario") == "Filtro d'aire"
    mid = sql("SELECT id FROM maestro_inventario WHERE parte='QA-10'")
    img = sql("SELECT id FROM imagenes")
    assert admin.abrir(f"adjunto.php?tipo=imagen&id={img}", binario=True) == PNG
    docid = sql("SELECT id FROM documentos")
    assert admin.abrir(f"adjunto.php?tipo=documento&id={docid}", binario=True) == pdf
    admin.abrir("uploads/images/"+sql("SELECT ruta_imagen FROM imagenes"), status=404)
    edit = dict(datos, update_id=mid, descripcion="Filtro editado")
    assert "Registro actualizado exitosamente" in admin.abrir("revisar_codigo.php", edit, [adjuntos[0]])
    assert sql("SELECT COUNT(*) FROM imagenes") == "2"
    assert "hasta cinco imágenes" in admin.abrir("revisar_codigo.php", edit, [adjuntos[0]]*4)
    assert sql("SELECT COUNT(*) FROM imagenes") == "2"
    assert "carga está incompleta" in admin.abrir("revisar_codigo.php", dict(edit,total_adjuntos=2), [adjuntos[0]])
    word = io.BytesIO()
    with zipfile.ZipFile(word, "w", zipfile.ZIP_DEFLATED) as z:
        z.writestr("[Content_Types].xml", '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>')
        z.writestr("word/document.xml", '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body/></w:document>')
    assert "Registro actualizado exitosamente" in admin.abrir("revisar_codigo.php", edit,
        [("documentos[]","ficha.docx","application/vnd.openxmlformats-officedocument.wordprocessingml.document",word.getvalue())])
    word_id = sql("SELECT id FROM documentos WHERE tipo='docx'")
    assert admin.abrir(f"adjunto.php?tipo=documento&id={word_id}", binario=True) == word.getvalue()
    nombre_word = sql("SELECT ruta_documento FROM documentos WHERE tipo='docx'")
    admin.abrir("revisar_codigo.php", dict(edit, **{"delete_doc[]":word_id}))
    assert not (doc/"uploads/documents"/nombre_word).exists()
    admin.abrir(f"adjunto.php?tipo=documento&id={word_id}",status=404)
    previos = set((doc/"uploads/images").iterdir())
    assert "formato admitido" in admin.abrir("crear_codigo.php", dict(datos, parte="rechazado"),
        [adjuntos[0], ("documentos[]","manual.pdf","application/pdf",b"no es un pdf")])
    assert previos == set((doc/"uploads/images").iterdir())
    assert sql("SELECT COUNT(*) FROM maestro_inventario WHERE parte='rechazado'") == "0"
    ffmpeg = os.environ.get("MINIMO_TEST_FFMPEG")
    if ffmpeg:
        video = tmp/"video.mp4"
        for segundos, valido in [(1, True), (121, False)]:
            subprocess.run([ffmpeg,"-v","error","-y","-f","lavfi","-i","color=size=16x16:rate=1",
                            "-t",str(segundos),"-c:v","mpeg4",str(video)],check=True, **HIDDEN)
            pagina = admin.abrir("revisar_codigo.php",edit,[("video","video.mp4","video/mp4",video.read_bytes())])
            assert ("Registro actualizado exitosamente" if valido else "supera los dos minutos") in pagina
        assert sql("SELECT COUNT(*) FROM videos") == "1"
    print("OK catálogo, adjuntos y reversión" + ("; MP4 de 1 y 121 segundos" if ffmpeg else "; MP4 omitido (FFmpeg opcional)"))
    admin.abrir("crear_codigo.php", dict(datos,parte="QA-100",descripcion="Segundo filtro",codigo_oem="OEM-2"))
    assert "Selecciona el repuesto" in admin.abrir("comparar.php?a1=filtro&a2=QA-100")
    cmp = admin.abrir("comparar.php?a1=QA-10&a2=QA-100")
    assert "Filtro editado" in cmp and "Segundo filtro" in cmp and "Sin imágenes" in cmp and "undefined" not in cmp
    ruta = "movimientos.php?codigo=QA-10"

    def movimiento(datos_mov, token=None):
        return admin.abrir(ruta, dict(articulo=mid,csrf=csrf,motivo="Verificación",solicitud=token or secrets.token_hex(16),**datos_mov))

    token = secrets.token_hex(16)
    entrada = dict(tipo="ENTRADA",cantidad=4,costo="10.00",bodega="NORTE")
    assert "Movimiento registrado." in movimiento(entrada, token)
    movimiento(entrada, token)
    assert "abrir el formulario" in movimiento(dict(entrada,cantidad=3), token)
    movimiento(dict(entrada,bodega="SUR",cantidad=6))
    assert sql("SELECT COUNT(*) FROM movimientos_stock") == "2"
    ficha = admin.abrir("inventario.php?search=1&cod=QA-10&desc=editado&oem=OEM-1")
    assert "NORTE" in ficha and "SUR" in ficha and "Unidades totales: 10" in ficha and "Costo total del stock: 100.00" in ficha
    assert "No se encontraron" in admin.abrir("inventario.php?search=1&cod=QA-10&oem=noexiste")
    assert "Selecciona un repuesto" in admin.abrir("inventario.php?search=1&cod=QA-10")
    norte, sur = [sql(f"SELECT id FROM inventario WHERE bodega='{b}'") for b in ["NORTE","SUR"]]
    assert "Movimiento registrado." in movimiento(dict(tipo="TRASLADO",cantidad=2,origen=norte,destino=sur))
    assert "destino" in movimiento(dict(tipo="TRASLADO",cantidad=1,origen=norte,destino=norte))
    assert "saldo" in movimiento(dict(tipo="SALIDA",cantidad=3,origen=norte))
    assert sql("SELECT cantidad FROM inventario WHERE bodega='NORTE'") == "2"
    movimiento(dict(tipo="AJUSTE",cantidad=-1,origen=sur))
    movimiento(dict(tipo="SALIDA",cantidad=1,origen=norte))
    movimiento(dict(tipo="ENTRADA",cantidad=1,costo="20.00",destino=norte))
    assert sql("SELECT costo_promedio FROM inventario WHERE bodega='NORTE'") == "15.00"
    assert sql("SELECT COUNT(*) FROM movimientos_stock") == "6"
    # Dos procesos PHP (sesiones y conexiones independientes) compiten por el mismo saldo.
    script = "require 'includes/db.php'; require 'includes/stock.php'; try { registrar_movimiento($conn,json_decode(stream_get_contents(STDIN),true),1); echo 'ok'; } catch(DomainException $e){echo 'rechazado';}"
    def salida(_):
        payload = dict(articulo=mid,tipo="SALIDA",origen=norte,cantidad=2,solicitud=secrets.token_hex(16),motivo="Concurrencia")
        return subprocess.run([PHP,"-r",script],cwd=doc,env=appenv,input=json.dumps(payload).encode(),capture_output=True,check=True,**HIDDEN).stdout
    with ThreadPoolExecutor(2) as pool:
        assert sorted(pool.map(salida, range(2))) == [b"ok",b"rechazado"]
    assert sql("SELECT cantidad FROM inventario WHERE bodega='NORTE'") == "0"
    print("OK búsquedas, comparación, saldos, costos, reintentos y salidas concurrentes")
    sql("INSERT INTO activos(activo,descripcion,planta) VALUES(101,'Unidad Norte','NORTE'),(102,'Unidad Sur','SUR')")
    sql("INSERT INTO satisfaccion_inventario(ot,activo_solicitado,fecha_solicitud,requerido_por,parte_maestro,cantidad_solicitada,asset_destino,diferencia_cant) VALUES(901,101,NOW(),'QA','QA-10',2,102,0),(902,101,NOW(),'QA','QA-10',3,102,10)")
    sat = admin.abrir("satisfaccion_inventario.php?diferencia_cant=0")
    assert ">901<" in "".join(sat.split()) and ">902<" not in "".join(sat.split())
    invalido = admin.abrir("satisfaccion_inventario.php?diferencia_cant=pendiente")
    assert "Revisa el valor de diferencia cant." in invalido and ">901<" not in "".join(invalido.split())
    sql("UPDATE satisfaccion_inventario SET costo_unitario=12.50 WHERE ot=901")
    for importe in ["12.50", "12%2C50"]:
        costo = admin.abrir("satisfaccion_inventario.php?costo_unitario="+importe)
        assert ">901<" in "".join(costo.split()) and ">902<" not in "".join(costo.split())
    assert "Unidad Sur" not in admin.abrir("activos.php?planta=NORTE")
    assert "Unidad Sur" in admin.abrir("activos.php?planta=NORTE&show_all=")
    user = dict(create=1,rut="11.111.111-1",nombre="Persona",apellido="Prueba",rol="STANDARD",clave=clave,csrf=csrf)
    user["perm[inventario]"]=1
    assert "Revisa el RUT" in admin.abrir("usuarios.php",dict(user,rut="11.111.111-2"))
    admin.abrir("usuarios.php",user)
    lector = Navegador(web)
    lector.ingresar("111111111",clave)
    assert "Inventario" in lector.abrir("inventario.php")
    for mod in ["usuarios","movimientos","crear_codigo","comparar","revisar_codigo","activos","satisfaccion_inventario"]:
        lector.abrir(mod+".php",status=403)
    uid = sql("SELECT id FROM users WHERE rol='STANDARD'")
    admin.abrir("usuarios.php",dict(update=1,user_id=uid,nombre="Persona",apellido="Prueba",rol="STANDARD",csrf=csrf))
    lector.abrir("inventario.php",status=403)
    lector.abrir(f"adjunto.php?tipo=imagen&id={img}",status=403)
    admin.abrir("crear_codigo.php",dict(datos,csrf=""),status=403)
    assert "Iniciar Sesión" in admin.abrir("logout.php")
    print("OK acceso, revocación en sesión activa, RUT y filtros de activos y satisfacción")


def main():
    if not PHP or not (BIN/"mysql_install_db.exe").is_file():
        raise SystemExit("Se requieren PHP en PATH y MariaDB para Windows (MINIMO_TEST_MARIADB).")
    with tempfile.TemporaryDirectory(prefix="minimo-aceptacion-") as directorio, ExitStack() as procesos:
        tmp = Path(directorio).resolve()
        assert tmp.parent == Path(tempfile.gettempdir()).resolve() and tmp.name.startswith("minimo-aceptacion-")
        doc = tmp/"web"
        doc.mkdir()
        for p in ROOT.glob("*.php"):
            shutil.copy2(p,doc/p.name)
        for carpeta in ["includes","css","js","bin"]:
            shutil.copytree(ROOT/carpeta,doc/carpeta)
        (tmp/"sesiones").mkdir()
        db = tmp/"db"
        db.mkdir()
        port = puerto()
        clave_root, clave_app, clave = (secrets.token_hex(18) for _ in range(3))
        subprocess.run([BIN/"mysql_install_db.exe",f"--datadir={db}",f"--password={clave_root}",f"--port={port}"],
                       cwd=tmp,capture_output=True,check=True,**HIDDEN)
        log = procesos.enter_context((tmp/"motor.log").open("wb"))
        maria = subprocess.Popen([BIN/"mysqld.exe","--no-defaults",f"--basedir={MYSQL}",f"--datadir={db}",f"--port={port}",
            "--bind-address=127.0.0.1","--skip-name-resolve",f"--tmpdir={tmp}","--standalone","--console"],cwd=tmp,stdout=log,stderr=log,**HIDDEN)
        procesos.callback(detener,maria)
        cli = ["--no-defaults","--protocol=tcp","--host=127.0.0.1",f"--port={port}","--user=root","--connect-timeout=2"]
        entorno_root = dict(os.environ,MYSQL_PWD=clave_root)
        def query(s,check=True):
            p = subprocess.run([BIN/"mysql.exe",*cli,"--batch","--skip-column-names","--default-character-set=utf8mb4"],
                               input=s.encode(),capture_output=True,env=entorno_root,**HIDDEN)
            if check and p.returncode:
                raise RuntimeError(p.stderr.decode(errors="replace").replace(clave_app,"[omitida]"))
            return p.stdout.decode("utf-8").strip()
        for _ in range(80):
            if query("SELECT 1",False) == "1": break
            if maria.poll() is not None: raise RuntimeError("MariaDB no inició")
            time.sleep(.15)
        else: raise RuntimeError("MariaDB no respondió")
        def apagar():
            subprocess.run([BIN/"mysqladmin.exe",*cli,"shutdown"],env=entorno_root,capture_output=True,timeout=15,**HIDDEN)
        procesos.callback(apagar)
        esquema = (ROOT/"schema.sql").read_text(encoding="utf-8")
        query(esquema)
        # Reproduce una instalación anterior con usuarios y sin la columna rol.
        query("CREATE DATABASE legado; CREATE TABLE legado.users LIKE minimoo_db.users; ALTER TABLE legado.users DROP COLUMN rol; INSERT INTO legado.users(rut,nombre,apellido,clave) VALUES('123456785','Existente','Prueba','anterior')")
        query(esquema.replace("minimoo_db","legado"))
        assert query("SELECT CONCAT(nombre,':',rol) FROM legado.users") == "Existente:STANDARD"
        query("CREATE USER 'minimo_app'@'127.0.0.1' IDENTIFIED BY '"+clave_app+"'; GRANT SELECT,INSERT,UPDATE,DELETE ON minimoo_db.* TO 'minimo_app'@'127.0.0.1'")
        appenv = dict(os.environ, MINIMO_DB_HOST="127.0.0.1",MINIMO_DB_PORT=str(port),MINIMO_DB_NAME="minimoo_db",MINIMO_DB_USER="minimo_app",MINIMO_DB_PASSWORD=clave_app)
        for args in [["admin","12345678-5","Persona","Admin"],["grupo","10","Filtros"]]:
            subprocess.run([PHP,"bin/inicializar.php",*args],cwd=doc,env=dict(appenv,MINIMO_ADMIN_PASSWORD=clave),check=True,capture_output=True,**HIDDEN)
        query(esquema)
        print("OK instalación limpia, migración con usuarios, arranque inicial y reaplicación")
        webport = puerto()
        web = f"http://127.0.0.1:{webport}/"
        registro = procesos.enter_context((tmp/"web.log").open("wb"))
        modulos = subprocess.check_output([PHP,"-m"], **HIDDEN).decode().lower().splitlines()
        extension_zip = [] if "zip" in modulos else ["-d","extension=zip"]
        servidor = subprocess.Popen([PHP,*extension_zip,"-d","session.save_path=../sesiones","-d","upload_tmp_dir=..","-d","display_errors=0",
            "-d","upload_max_filesize=32M","-d","post_max_size=96M","-S",f"127.0.0.1:{webport}","router.php"],
            cwd=doc,env=appenv,stdout=registro,stderr=registro,**HIDDEN)
        procesos.callback(detener,servidor)
        for _ in range(60):
            try:
                Navegador(web).abrir("index.php")
                break
            except error.URLError: time.sleep(.1)
        else: raise RuntimeError("El servidor PHP no respondió")
        probar(web,lambda s: query("USE minimoo_db;\n"+s),clave,appenv,doc,tmp)
        registro.flush()
        avisos = [line for line in (tmp/"web.log").read_text(errors="replace").splitlines()
                  if re.search(r"PHP (Warning|Deprecated|Fatal error|Notice):",line)]
        assert not avisos, avisos[:2]


if __name__ == "__main__":
    main()

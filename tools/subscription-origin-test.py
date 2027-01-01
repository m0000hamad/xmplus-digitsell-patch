"""Run with Python 3, OpenSSL and PHP CLI with ext-curl."""
import os
import pathlib
import socket
import ssl
import subprocess
import tempfile
import threading

root = pathlib.Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as tmp, socket.socket() as sock:
    cert = str(pathlib.Path(tmp) / 'cert.pem')
    key = str(pathlib.Path(tmp) / 'key.pem')
    subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-days','1',
                    '-subj','/CN=origin.example','-addext','subjectAltName=DNS:origin.example',
                    '-keyout',key,'-out',cert], check=True, stderr=subprocess.PIPE)
    ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    ctx.load_cert_chain(cert,key)
    ctx.maximum_version = ssl.TLSVersion.TLSv1_2
    sock.bind(('127.0.0.1',0))
    sock.listen()
    sock.settimeout(10)
    port = sock.getsockname()[1]
    seen = []
    def serve():
        for _ in range(2):
            conn, _ = sock.accept()
            with conn:
                conn.settimeout(5)
                try:
                    with ctx.wrap_socket(conn,server_side=True) as tls:
                        seen.append(tls.recv(1024))
                except (ssl.SSLError, ConnectionError):
                    pass
    worker = threading.Thread(target=serve,daemon=True)
    worker.start()
    php = ['php']
    if os.name == 'nt':
        binary = subprocess.check_output(['php','-r','echo PHP_BINARY;']).decode()
        php += ['-n','-d','extension_dir='+str(pathlib.Path(binary).parent/'ext'),'-d','extension=curl']
    subprocess.run(php + ['-d','curl.cainfo='+chr(34)+cert+chr(34),'-r',r"""
        use App\Patch\SubscriptionOrigin as Origin;
        require 'patch/app/Patch/SubscriptionOrigin.php';
        $ip = '127.0.0.1';
        $good = 'https://origin.example:' . $argv[1];
        if (Origin::validate($good, $ip) !== null) exit(1);
        if (!Origin::validate('https://cdn.example:' . $argv[1], $ip)) exit(2);
        if (!Origin::validate($good, 'bad-ip')) exit(3);
        if (Origin::validate($good, '') !== null || Origin::validate('', $ip) !== null) exit(4);
        if (Origin::resolve('https://origin.example/link/test', '::1') !== 'origin.example:443:[::1]') exit(5);
    """,str(port)],check=True,cwd=root)
    worker.join(8)
    assert not worker.is_alive() and seen and not any(seen), seen
    print('PASS verified origin, wrong certificate name, no HTTP payload, custom port and IPv6')

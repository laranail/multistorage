#!/usr/bin/env python3
"""Start throwaway FTP, FTPS and SFTP servers on this machine and run RemoteDisksTest against them.

    python3 -m venv build/servers && build/servers/bin/pip install pyftpdlib pyopenssl asyncssh
    build/servers/bin/python tests/servers.py

Users, passwords, keys and the certificate are generated for each run, the servers listen on 127.0.0.1
only, and everything they stored is deleted at the end. PHP=/path/to/php picks another PHP.
"""
import asyncio
import datetime
import hashlib
import ipaddress
import json
import logging
import os
import pathlib
import secrets
import subprocess
import sys
import tempfile
import threading

import asyncssh
from cryptography import x509
from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import ec
from pyftpdlib.authorizers import DummyAuthorizer
from pyftpdlib.handlers import FTPHandler, TLS_FTPHandler
from pyftpdlib.servers import FTPServer

HOST = "127.0.0.1"
ROOT = pathlib.Path(__file__).resolve().parent.parent


def certificate(path):
    key = ec.generate_private_key(ec.SECP256R1())
    name = x509.Name([x509.NameAttribute(x509.NameOID.COMMON_NAME, "localhost")])
    now = datetime.datetime.now(datetime.timezone.utc)
    cert = (
        x509.CertificateBuilder()
        .subject_name(name).issuer_name(name).public_key(key.public_key())
        .serial_number(x509.random_serial_number())
        .not_valid_before(now - datetime.timedelta(days=1))
        .not_valid_after(now + datetime.timedelta(days=1))
        .add_extension(x509.SubjectAlternativeName([x509.IPAddress(ipaddress.ip_address(HOST))]), False)
        .sign(key, hashes.SHA256())
    )
    path.write_bytes(
        key.private_bytes(
            serialization.Encoding.PEM, serialization.PrivateFormat.PKCS8, serialization.NoEncryption()
        ) + cert.public_bytes(serialization.Encoding.PEM)
    )
    return str(path)


def ftp_server(handler_class, home, login, cert=None):
    authorizer = DummyAuthorizer()
    authorizer.add_user(login["username"], login["password"], str(home), perm="elradfmwMT")
    settings = {"authorizer": authorizer}
    if cert:
        settings |= {"certfile": cert, "tls_control_required": True, "tls_data_required": True}
    server = FTPServer((HOST, 0), type("Handler", (handler_class,), settings))
    return server, server.address[1]


class SshServer(asyncssh.SSHServer):
    login = {}
    key = None

    def begin_auth(self, username):
        return True

    def password_auth_supported(self):
        return True

    def validate_password(self, username, password):
        return username == self.login["username"] and password == self.login["password"]

    def public_key_auth_supported(self):
        return True

    def validate_public_key(self, username, key):
        return username == self.login["username"] and key == self.key.convert_to_public()


def fingerprint(key):
    """The form league/flysystem-sftp-v3 compares: SHA-512 of the key, in pairs separated by colons."""
    digest = hashlib.sha512(key.public_data).hexdigest()
    return ":".join(digest[i:i + 2] for i in range(0, len(digest), 2))


async def main(home):
    logging.basicConfig(level=logging.ERROR)
    login = {"username": "tester", "password": secrets.token_urlsafe(18)}
    SshServer.login = login
    SshServer.key = asyncssh.generate_private_key("ssh-ed25519")
    host_key = asyncssh.generate_private_key("ssh-ed25519")

    folders = {name: home / name for name in ("ftp", "ftps", "sftp")}
    for folder in folders.values():
        folder.mkdir()

    ftp, ftp_port = ftp_server(FTPHandler, folders["ftp"], login)
    ftps, ftps_port = ftp_server(TLS_FTPHandler, folders["ftps"], login, certificate(home / "cert.pem"))
    # Both FTP servers share pyftpdlib's one event loop.
    threading.Thread(target=ftp.serve_forever, kwargs={"handle_exit": False}, daemon=True).start()

    ssh = await asyncssh.create_server(
        SshServer, HOST, 0, server_host_keys=[host_key],
        sftp_factory=lambda chan: asyncssh.SFTPServer(chan, chroot=str(folders["sftp"])),
    )
    sftp = {"host": HOST, "port": ssh.get_port(), "username": login["username"], "root": "/"}

    servers = {
        "ftp": {"host": HOST, "port": ftp_port, **login},
        "ftps": {"host": HOST, "port": ftps_port, "ssl": True, **login},
        "sftp": {**sftp, "password": login["password"], "host_fingerprint": fingerprint(host_key)},
        "sftp with a key": {**sftp, "private_key": SshServer.key.export_private_key().decode()},
    }
    command = [os.environ.get("PHP", "php"), "vendor/bin/phpunit", "--fail-on-skipped", "--filter", "RemoteDisksTest", *sys.argv[1:]]
    environment = {**os.environ, "MULTISTORAGE_TEST_SERVERS": json.dumps(servers)}

    return await asyncio.to_thread(lambda: subprocess.run(command, cwd=ROOT, env=environment).returncode)


if __name__ == "__main__":
    with tempfile.TemporaryDirectory(prefix="multistorage-") as directory:
        status = asyncio.run(main(pathlib.Path(directory)))
    sys.exit(status)

"""Non-deleting first deployment to the Shifa test domain."""
import argparse
import ftplib
import io
import os
from pathlib import Path, PurePosixPath
import re
import ssl
import subprocess
import sys

TARGET = "/shifa-hospital.freedev.app/htdocs/"
PHP_DIRS = {
    "admin", "admissions", "appointments", "auth", "billing", "dashboard",
    "departments", "doctors", "errors", "includes", "laboratory",
    "medical_records", "patients", "pharmacy", "reports",
}
FIXED = {
    ".htaccess", "index.php", "config/.htaccess", "config/config.php",
    "config/database.php", "config/local.example.php", "database/.htaccess",
    "database/bootstrap.php", "database/schema.sql", "database/seed.sql",
}
GUARDS = {".htaccess", "config/.htaccess", "database/.htaccess", "includes/.htaccess"}
ASSET_TYPES = {".css", ".js", ".svg", ".woff", ".woff2", ".png", ".jpg", ".jpeg",
               ".webp", ".ico", ".gif"}


def allowed(path):
    parts = path.parts
    return (
        path.as_posix() in FIXED
        or len(parts) > 1 and parts[0] in PHP_DIRS
        and (path.suffix == ".php" or path.name == ".htaccess")
        or len(parts) > 1 and parts[0] == "assets"
        and (path.suffix in ASSET_TYPES or path.name in {"LICENSE", "LICENSE.txt"})
    )


def priority(path):
    name = path.as_posix()
    return (0 if name in GUARDS else 2 if name == "index.php" else 1, name)


def tracked_publish_files():
    raw = subprocess.check_output(["git", "ls-files", "-z"])
    files = []
    for value in raw.split(b"\0"):
        if not value:
            continue
        name = value.decode("utf-8")
        path = PurePosixPath(name)
        if not allowed(path):
            continue
        if not all(re.fullmatch(r"[A-Za-z0-9_.-]+", part) and part not in {".", ".."}
                   for part in path.parts):
            sys.exit("Invalid path in deployment file set.")
        disk = Path(name)
        if not disk.is_file() or any(p.is_symlink() for p in (disk, *disk.parents)):
            sys.exit(f"Refusing missing or linked file: {name}")
        files.append(path)
    required = FIXED | GUARDS | {"auth/login.php"}
    if required - {p.as_posix() for p in files}:
        sys.exit("A required application file or directory guard is missing.")
    for guard in GUARDS - {".htaccess"}:
        if Path(guard).read_text().strip() != "Require all denied":
            sys.exit(f"Invalid private directory guard: {guard}")
    return sorted(files, key=priority)


def connect():
    host = os.environ.get("FTP_SERVER", "").strip()
    user = os.environ.get("FTP_USERNAME", "")
    pwd = os.environ.get("FTP_PASSWORD", "")
    if not re.fullmatch(r"[A-Za-z0-9.-]+", host) or not user or not pwd:
        sys.exit("Missing or invalid FTP Actions secrets.")
    ftp = ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=30)
    try:
        ftp.connect(host, 21)
        ftp.auth()
        ftp.login(user, pwd)
        ftp.prot_p()
        ftp.cwd(TARGET)
    except ftplib.all_errors as exc:
        ftp.close()
        sys.exit(f"Cannot open the target directory over FTPS ({type(exc).__name__}).")
    return ftp


def received_bytes(ftp, name):
    output = io.BytesIO()
    ftp.retrbinary("RETR " + name, output.write)
    return output.getvalue()


def check_first_install_target(ftp):
    # Refuse to replace any existing, different site entry or root Apache rules.
    for name in ("index.html", "index.htm", "index.php", ".htaccess"):
        try:
            current = received_bytes(ftp, name)
        except ftplib.error_perm as exc:
            if str(exc).startswith("550"):
                continue
            raise
        local = Path(name)
        if name not in FIXED or current != local.read_bytes():
            sys.exit(f"First deployment stopped to preserve an existing {name}.")


def upload(ftp, files):
    check_first_install_target(ftp)
    made = set()
    for path in files:
        for parent in reversed(path.parents):
            if parent == PurePosixPath(".") or parent in made:
                continue
            name = parent.as_posix()
            try:
                ftp.mkd(name)
            except ftplib.error_perm:
                # An existing directory is fine, but confirm that CWD succeeds.
                ftp.cwd(name)
                ftp.cwd(TARGET)
            made.add(parent)
        with open(path, "rb") as fp:
            ftp.storbinary("STOR " + path.as_posix(), fp)
        if path.as_posix() in GUARDS or path.as_posix() == "index.php":
            if received_bytes(ftp, path.as_posix()) != Path(path).read_bytes():
                sys.exit(f"Upload read-back did not match: {path}")
        print(f"Uploaded {path}", flush=True)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--check", action="store_true")
    args = parser.parse_args()
    files = tracked_publish_files()
    if args.check:
        for file in files:
            if file.suffix == ".php":
                subprocess.run(["php", "-l", str(file)], check=True,
                               stdout=subprocess.DEVNULL)
        print(f"Validated {len(files)} publishable files. No server connection was made.")
        return
    try:
        with connect() as ftp:
            upload(ftp, files)
    except ftplib.all_errors as exc:
        sys.exit(f"FTPS upload did not complete ({type(exc).__name__}). "
                 "Review the last successful path before retrying.")
    print(f"Uploaded {len(files)} files; verified the entry point and directory guards.")
    print("No files were deleted. config/local.php was not uploaded.")


if __name__ == "__main__":
    main()

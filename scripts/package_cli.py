"""Create a local, deterministic CLI candidate. No network or publication."""
import argparse
import hashlib
import os
import stat
import tempfile
from pathlib import Path
import sys
import zipfile

ROOT = Path(__file__).resolve().parents[1]
MAX_PACKAGE_BYTES = 2_000_000
PREFIX = "catalogo-municipios-0.1.0/"
FILES = {
    "README.md": "docs/USO_CANDIDATO.md",
    "main.php": "main.php",
    "catalog.php": "catalog.php",
    "atualizar-ibge.php": "atualizar-ibge.php",
    "src/Catalog.php": "src/Catalog.php",
    "src/CatalogFile.php": "src/CatalogFile.php",
    "src/IbgeCache.php": "src/IbgeCache.php",
    "src/PopulationTotalOverflow.php": "src/PopulationTotalOverflow.php",
    "examples/catalogo.json": "examples/catalogo.json",
    "examples/catalogo-com-coordenadas.json": "examples/catalogo-com-coordenadas.json",
}
FIXTURES = {
    "examples/catalogo.json": "d9381450ac2c87528f36367fa1f725c83b5919a751cc02d8e6dae0b0a3dc864a",
    "examples/catalogo-com-coordenadas.json": "ce957a4c9435bb13972192b96e2dfa3e1bfe5acf790c6c21535316c3e711ef85",
}


def sha(data):
    return hashlib.sha256(data).hexdigest()


def verify(path):
    """Validate this exact candidate format without extracting any members."""
    if not stat.S_ISREG(path.lstat().st_mode):
        raise ValueError("ZIP deve ser arquivo regular")
    flags = os.O_RDONLY | getattr(os, "O_NOFOLLOW", 0) | getattr(os, "O_NONBLOCK", 0)
    with os.fdopen(os.open(path, flags), "rb") as handle:
        info = os.fstat(handle.fileno())
        if not stat.S_ISREG(info.st_mode) or info.st_size > MAX_PACKAGE_BYTES:
            raise ValueError("ZIP não regular ou excede 2 MB")
        with zipfile.ZipFile(handle) as archive:
            expected = {PREFIX + name for name in (*FILES, "SHA256SUMS")}
            entries = archive.infolist()
            if len(entries) != len(expected) or {entry.filename for entry in entries} != expected:
                raise ValueError("Lista de arquivos inesperada ou duplicada")
            if sum(entry.file_size for entry in entries) > MAX_PACKAGE_BYTES:
                raise ValueError("Conteúdo excede 2 MB")
            contents = {}
            for entry in entries:
                if (entry.compress_type != zipfile.ZIP_STORED
                        or entry.create_system != 3
                        or not stat.S_ISREG(entry.external_attr >> 16)
                        or entry.flag_bits & 1):
                    raise ValueError("Membro não regular ou formato incompatível")
                name = entry.filename.removeprefix(PREFIX)
                contents[name] = archive.read(entry)
            manifest = contents.pop("SHA256SUMS")
            expected_manifest = "".join(
                f"{sha(data)}  {name}\n" for name, data in sorted(contents.items())
            ).encode()
            if manifest != expected_manifest:
                raise ValueError("Manifesto SHA256SUMS divergente")
            for name, source in FILES.items():
                if source in FIXTURES and sha(contents[name]) != FIXTURES[source]:
                    raise ValueError("Fixture divergente")
        after = os.fstat(handle.fileno())
        if (info.st_size, info.st_mtime_ns, info.st_ctime_ns) != (
                after.st_size, after.st_mtime_ns, after.st_ctime_ns):
            raise ValueError("ZIP mudou durante a verificação")


def build(destination):
    files = {}
    for target, path in FILES.items():
        source = ROOT / path
        if source.resolve(strict=True) != source or not source.is_file():
            raise ValueError(f"Origem não regular: {path}")
        content = source.read_bytes()
        if path in FIXTURES and sha(content) != FIXTURES[path]:
            raise ValueError(f"Fixture alterada: {path}")
        files[target] = content
    files["SHA256SUMS"] = "".join(
        f"{sha(data)}  {name}\n" for name, data in sorted(files.items())
    ).encode()
    # Write and close the archive privately before exclusive publication.
    # Keep staging on the destination filesystem so a hard link can publish it.
    with tempfile.TemporaryDirectory(prefix=".municipios-package-", dir=destination.parent) as temporary:
        staged = Path(temporary) / "candidate.zip"
        with os.fdopen(os.open(staged, os.O_RDWR | os.O_CREAT | os.O_EXCL, 0o600), "w+b") as handle:
            with zipfile.ZipFile(handle, "w", compression=zipfile.ZIP_STORED) as archive:
                for name, data in sorted(files.items()):
                    info = zipfile.ZipInfo(PREFIX + name, (1980, 1, 1, 0, 0, 0))
                    info.create_system = 3
                    info.external_attr = 0o100644 << 16
                    archive.writestr(info, data)
        verify(staged)
        os.link(staged, destination)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    group = parser.add_mutually_exclusive_group(required=True)
    group.add_argument("destination", type=Path, nargs="?")
    group.add_argument("--verify", type=Path, metavar="ZIP", help="validar ZIP antes de extrair")
    args = parser.parse_args()
    try:
        if args.verify is not None:
            verify(args.verify)
            print("ZIP válido")
        else:
            build(args.destination)
    except (OSError, ValueError, zipfile.BadZipFile, RuntimeError, NotImplementedError) as error:
        print(f"Pacote recusado: {error}", file=sys.stderr)
        return 2
    return 0


if __name__ == "__main__":
    sys.exit(main())

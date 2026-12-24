"""Create a local, deterministic CLI candidate. No network or publication."""
import argparse
import hashlib
from pathlib import Path
import sys
import zipfile

ROOT = Path(__file__).resolve().parents[1]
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
    # Exclusive open preserves existing artifacts, including dangling symlinks.
    with destination.open("xb") as handle:
        try:
            with zipfile.ZipFile(handle, "w", compression=zipfile.ZIP_STORED) as archive:
                for name, data in sorted(files.items()):
                    info = zipfile.ZipInfo(PREFIX + name, (1980, 1, 1, 0, 0, 0))
                    info.create_system = 3
                    info.external_attr = 0o100644 << 16
                    archive.writestr(info, data)
        except BaseException:
            destination.unlink()
            raise


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("destination", type=Path)
    args = parser.parse_args()
    try:
        build(args.destination)
    except (OSError, ValueError) as error:
        print(f"Pacote recusado: {error}", file=sys.stderr)
        return 2
    return 0


if __name__ == "__main__":
    sys.exit(main())

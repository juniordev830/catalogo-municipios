"""Exercise package boundaries and real CLI from an extracted directory."""
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import unittest
import zipfile

ROOT = Path(__file__).resolve().parents[1]
PHP = os.environ.get("PHP", "php")
EXPECTED = {
    "README.md", "main.php", "catalog.php", "atualizar-ibge.php",
    "src/Catalog.php", "src/CatalogFile.php", "src/IbgeCache.php",
    "src/PopulationTotalOverflow.php", "examples/catalogo.json",
    "examples/catalogo-com-coordenadas.json", "SHA256SUMS",
}
def command(args, cwd):
    return subprocess.run(args, cwd=cwd, capture_output=True, text=True, timeout=30)

def digest(blob):
    return hashlib.sha256(blob).hexdigest()


class PackageTests(unittest.TestCase):
    def test_reproducible_read_only_package(self):
        with tempfile.TemporaryDirectory() as temp:
            base = Path(temp)
            source = base / "source"
            shutil.copytree(ROOT, source, ignore=shutil.ignore_patterns(".git", "vendor", "build"))
            for name in ("ibge-municipios.json", ".env", "examples/private.json"):
                (source / name).write_text("EXCLUIR_DADOS", encoding="utf-8")
            script = source / "scripts/package_cli.py"
            a, b = base / "one.zip", base / "two.zip"
            for dest in (a, b):
                result = command([sys.executable, str(script), str(dest)], source)
                self.assertEqual(result.returncode, 0, result.stderr)
            self.assertEqual(a.read_bytes(), b.read_bytes())
            original = a.read_bytes()
            self.assertNotEqual(command([sys.executable, str(script), str(a)], source).returncode, 0)
            self.assertEqual(a.read_bytes(), original)
            symlink = base / "symlink.zip"
            symlink.symlink_to(base / "missing.zip")
            self.assertNotEqual(command([sys.executable, str(script), str(symlink)], source).returncode, 0)
            self.assertTrue(symlink.is_symlink())
            self.assertFalse((base / "missing.zip").exists())
            unpack = base / "clean"
            with zipfile.ZipFile(a) as z:
                members = {name.removeprefix("catalogo-municipios-0.1.0/") for name in z.namelist()}
                self.assertEqual(members, EXPECTED)
                self.assertTrue(all(b"EXCLUIR_DADOS" not in z.read(name) for name in z.namelist()))
                self.assertIsNone(z.testzip())
                z.extractall(unpack)
            app = unpack / "catalogo-municipios-0.1.0"
            for line in (app / "SHA256SUMS").read_text().splitlines():
                sha, path = line.split("  ", 1)
                self.assertEqual(digest((app / path).read_bytes()), sha)
            fixture = app / "examples/catalogo.json"
            before = digest(fixture.read_bytes())
            result = command([PHP, "catalog.php", str(fixture), "--uf=RN", "--termo=natal"], app)
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertEqual(json.loads(result.stdout)["total"], 1)
            result = command([PHP, "catalog.php", str(fixture), "--uf=RN", "--format=csv"], app)
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertIn("Natal", result.stdout)
            result = command([PHP, "catalog.php", "examples/catalogo-com-coordenadas.json", "--format=geojson"], app)
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertEqual(len(json.loads(result.stdout)["features"]), 2)
            self.assertEqual(command([PHP, "main.php", "--self-test"], app).returncode, 0)
            self.assertEqual(digest(fixture.read_bytes()), before)
            # A replaced fixture is not an approved input to the packager.
            (source / "examples/catalogo.json").write_text("EXCLUIR_DADOS")
            forbidden = base / "forbidden.zip"
            self.assertNotEqual(command([sys.executable, str(script), str(forbidden)], source).returncode, 0)
            self.assertFalse(forbidden.exists())
            replaced = source / "examples/catalogo.json"
            replaced.unlink()
            replaced.symlink_to(ROOT / "examples/catalogo.json")
            self.assertNotEqual(command([sys.executable, str(script), str(forbidden)], source).returncode, 0)
            self.assertFalse(forbidden.exists())


if __name__ == "__main__":
    unittest.main()

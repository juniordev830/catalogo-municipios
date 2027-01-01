"""Exercise package boundaries and real CLI from an extracted directory."""
import importlib.util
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
from unittest.mock import patch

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
    def test_verify_before_extracting(self):
        script = ROOT / "scripts/package_cli.py"
        with tempfile.TemporaryDirectory() as temp:
            folder = Path(temp)
            good = folder / "good.zip"
            self.assertEqual(command([sys.executable, str(script), str(good)], ROOT).returncode, 0)
            self.assertEqual(command([sys.executable, str(script), "--verify", str(good)], ROOT).returncode, 0)
            with zipfile.ZipFile(good) as archive:
                members = [(entry, archive.read(entry)) for entry in archive.infolist()]
            for variant in ("missing", "extra", "traversal", "duplicate", "bad_hash", "bad_fixture", "symlink", "large"):
                with self.subTest(variant=variant):
                    target = folder / (variant + ".zip")
                    with zipfile.ZipFile(target, "w") as archive:
                        for entry, data in members:
                            if variant == "missing" and entry.filename.endswith("/main.php"):
                                continue
                            if variant == "bad_hash" and entry.filename.endswith("/main.php"):
                                data += b"changed"
                            if variant == "bad_fixture" and entry.filename.endswith("/examples/catalogo.json"):
                                data += b"changed"
                            if variant == "bad_fixture" and entry.filename.endswith("/SHA256SUMS"):
                                fixture = next(blob for member, blob in members
                                               if member.filename.endswith("/examples/catalogo.json"))
                                data = data.replace(digest(fixture).encode(), digest(fixture + b"changed").encode())
                            if variant == "symlink" and entry.filename.endswith("/main.php"):
                                entry = zipfile.ZipInfo(entry.filename)
                                entry.create_system = 3
                                entry.external_attr = 0o120777 << 16
                            archive.writestr(entry, data)
                        if variant in ("extra", "traversal", "large"):
                            name = "../outside" if variant == "traversal" else "extra"
                            archive.writestr(name, b"x" * (2000001 if variant == "large" else 1))
                        if variant == "duplicate":
                            archive.writestr(members[0][0].filename, b"duplicate")
                    before = digest(target.read_bytes())
                    result = command([sys.executable, str(script), "--verify", str(target)], ROOT)
                    self.assertEqual(result.returncode, 2, result.stdout + result.stderr)
                    self.assertEqual(digest(target.read_bytes()), before)

    def test_publish_only_complete_zip(self):
        spec = importlib.util.spec_from_file_location("packager", ROOT / "scripts/package_cli.py")
        packager = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(packager)
        with tempfile.TemporaryDirectory() as temp:
            folder = Path(temp)
            output = folder / "report.zip"
            real_write = zipfile.ZipFile.writestr

            def verify_not_published(archive, *args, **kwargs):
                self.assertFalse(output.exists(), "ZIP parcial publicado")
                return real_write(archive, *args, **kwargs)

            with patch.object(zipfile.ZipFile, "writestr", new=verify_not_published):
                packager.build(output)
            with zipfile.ZipFile(output) as archive:
                self.assertIsNone(archive.testzip())
            self.assertEqual(list(folder.iterdir()), [output])

    def test_concurrent_destination_preserved(self):
        spec = importlib.util.spec_from_file_location("packager", ROOT / "scripts/package_cli.py")
        packager = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(packager)
        with tempfile.TemporaryDirectory() as temp:
            folder = Path(temp)
            output = folder / "report.zip"
            real_write = zipfile.ZipFile.writestr
            written = False

            def write_concurrent(archive, *args, **kwargs):
                nonlocal written
                if not written:
                    written = True
                    with output.open("xb") as handle:
                        handle.write(b"outro pacote")
                return real_write(archive, *args, **kwargs)

            with patch.object(zipfile.ZipFile, "writestr", new=write_concurrent):
                with self.assertRaises(FileExistsError):
                    packager.build(output)
            self.assertEqual(output.read_bytes(), b"outro pacote")
            self.assertEqual(list(folder.iterdir()), [output])

    @unittest.skipUnless(sys.platform == "linux", "requires Linux file-size limit")
    def test_failed_write_leaves_no_destination(self):
        with tempfile.TemporaryDirectory() as temp:
            folder = Path(temp)
            output = folder / "failed.zip"
            script = (
                "import resource, signal, runpy, sys;"
                "signal.signal(signal.SIGXFSZ, signal.SIG_IGN);"
                "resource.setrlimit(resource.RLIMIT_FSIZE, (1024, 1024));"
                "sys.argv = sys.argv[1:];"
                "runpy.run_path(sys.argv[0], run_name='__main__')"
            )
            result = command([sys.executable, "-c", script,
                              str(ROOT / "scripts/package_cli.py"), str(output)], ROOT)
            self.assertEqual(result.returncode, 2, result.stderr)
            self.assertEqual(list(folder.iterdir()), [])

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
            result = command([PHP, "catalog.php", str(fixture), "--uf=RN", "--format=cobertura"], app)
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertEqual(json.loads(result.stdout)["cobertura_por_uf"]["RN"]["total"], 2)
            result = command([PHP, "catalog.php", str(fixture), "--uf=RN",
                              "--format=faixas-populacao", "--limit=1"], app)
            self.assertEqual(result.returncode, 0, result.stderr)
            self.assertEqual(json.loads(result.stdout), {"total": 2, "faixas_por_uf": {
                "RN": {"sem_dado": 2, "0_a_9999": 0, "10000_a_99999": 0,
                       "100000_a_999999": 0, "1000000_ou_mais": 0}}})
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

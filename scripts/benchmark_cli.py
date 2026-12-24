"""Measure serial CLI queries on synthetic data only; no SLA or network."""
import json
import os
from pathlib import Path
import statistics
import subprocess
import tempfile
import time

ROOT = Path(__file__).resolve().parents[1]
PHP = os.environ.get("PHP", "php")


def main():
    print(subprocess.check_output([PHP, "-v"], text=True).splitlines()[0])
    with tempfile.TemporaryDirectory() as temp:
        for count in (100, 1000, 10000):
            path = Path(temp) / "synthetic.json"
            path.write_text(json.dumps({
                "fonte": "Fictício", "atualizado_em": "2026-12-24",
                "municipios": [
                    {"id": i, "nome": f"Município fictício {i:05}",
                     "uf": "RN", "populacao": i}
                    for i in range(1, count + 1)
                ],
            }, ensure_ascii=False), encoding="utf-8")
            samples = []
            for iteration in range(12):
                start = time.perf_counter()
                result = subprocess.run([
                    PHP, str(ROOT / "catalog.php"), str(path), "--uf=RN",
                    "--sort=nome", "--limit=100", "--format=csv",
                ], capture_output=True, timeout=30, check=True)
                elapsed = (time.perf_counter() - start) * 1000
                if len(result.stdout.splitlines()) != 101:
                    raise RuntimeError("Saída CSV inesperada")
                if iteration >= 2:
                    samples.append(elapsed)
            print(json.dumps({
                "records": count, "bytes": path.stat().st_size,
                "median_ms": round(statistics.median(samples), 2),
                "max_ms": round(max(samples), 2),
            }))


if __name__ == "__main__":
    main()

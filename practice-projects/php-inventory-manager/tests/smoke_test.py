import http.cookiejar
import pathlib
import re
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time
import urllib.parse
import urllib.request

# Run against an isolated copy, not the developer's inventory.
source = pathlib.Path(__file__).resolve().parents[1] / "public"
with tempfile.TemporaryDirectory() as tmp:
    root = pathlib.Path(tmp)
    shutil.copytree(source, root / "public")
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    base = f"http://127.0.0.1:{port}"
    server = subprocess.Popen(
        ["php", "-S", f"127.0.0.1:{port}", "-t", str(root / "public")],
        stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL
    )
    client = urllib.request.build_opener(
        urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())
    )

    def request(path="/", fields=None):
        data = urllib.parse.urlencode(fields).encode() if fields is not None else None
        with client.open(base + path, data, timeout=5) as response:
            return response.read().decode()

    try:
        for _ in range(40):
            try:
                page = request()
                break
            except (OSError, urllib.error.URLError):
                time.sleep(0.1)
        else:
            raise RuntimeError("PHP server did not start; check PDO SQLite.")
        token = re.search(r'name="csrf" value="([^"]+)"', page).group(1)
        fields = dict(csrf=token, action="save", id=0, sku="TEST-01",
                      name="Test product", quantity=3, reorder_level=5, price="12.99")
        assert "Invalid form token" in request(fields={**fields, "csrf": "invalid"})
        page = request(fields=fields)
        assert "Product saved." in page and "$38.97" in page and "3 (low)" in page
        with sqlite3.connect(root / "data" / "inventory.sqlite") as db:
            product_id, = db.execute("SELECT id FROM products WHERE sku='TEST-01'").fetchone()
        assert "SKU already exists" in request(fields=fields)
        assert "nonnegative price" in request(fields={**fields, "sku": "BAD", "price": "-1"})
        assert "Test product" in request("/?q=TEST-01&low=1")
        assert "No products found." in request("/?q=NO-MATCH")
        page = request(fields={**fields, "id": product_id, "quantity": 10})
        assert "$129.90" in page and "10 (low)" not in page
        assert "No products found." in request("/?low=1")
        assert "Test product" in request()
        page = request(fields=dict(csrf=token, action="delete", id=product_id))
        assert "Product removed." in page and "No products found." in page
        print("PASS: CSRF, create, duplicate SKU, validation, search, low stock, edit, persistence, delete")
    finally:
        server.terminate()
        server.wait(timeout=5)

"""Exercise the real one-at-a-time form, session, and redirects with disposable data."""
import http.cookiejar
from pathlib import Path
import re
import shutil
import socket
import subprocess
import tempfile
import time
from urllib.error import HTTPError, URLError
from urllib.parse import urlencode
from urllib.request import build_opener, HTTPCookieProcessor

SOURCE = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as directory:
    root = Path(directory)
    for file in SOURCE.glob('*.php'):
        shutil.copy(file, root / file.name)
    (root / 'fixture.json').write_text('[]')
    (root / 'config.local.php').write_text("<?php return ['recipes_file'=>__DIR__.'/fixture.json'];")
    with socket.socket() as listener:
        listener.bind(('127.0.0.1', 0))
        port = listener.getsockname()[1]
    base = f'http://127.0.0.1:{port}/'
    server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', '-t', directory],
                              stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    try:
        client = build_opener(HTTPCookieProcessor(http.cookiejar.CookieJar()))
        for _ in range(30):
            try:
                with client.open(base, timeout=2) as initial:
                    token = re.search(r'name="csrf" value="([a-f0-9]+)"', initial.read().decode())[1]
                break
            except URLError:
                time.sleep(.1)
        else:
            raise RuntimeError('Isolated PHP server did not start')

        def submit(**form):
            data = urlencode({'csrf': token, **form}).encode()
            with client.open(base, data, timeout=3) as response:
                return response.read().decode(), response.geturl()

        ingredients = ['orange', 'parmesan', 'honey', 'coconut', 'tahini',
                       'caraway', 'anise', 'papaya', 'mandarin', 'turnip', 'lemongrass', 'lotus']
        for i, ingredient in enumerate(ingredients, 1):
            html, url = submit(finder_action='add', ingredient=ingredient)
            assert html.count('name="remove_ingredient"') == i
            assert 'aria-label="Remove ' + ingredient + '"' in html
            assert ingredient not in url and 'use_exclusions=1' in url
        html, _ = submit(finder_action='add', ingredient=' HONEY ')
        assert html.count('name="remove_ingredient"') == 12
        html, _ = submit(finder_action='add', ingredient='milk, cabbage')
        assert 'Enter one ingredient name at a time' in html and html.count('name="remove_ingredient"') == 12
        html, _ = submit(remove_ingredient='honey', ingredient='pending', **{'diet[]': 'vegetarian'})
        assert 'aria-label="Remove honey"' not in html and 'aria-label="Remove pending"' not in html
        assert 'value="vegetarian" checked' in html and html.count('name="remove_ingredient"') == 11
        html, _ = submit(finder_action='clear-ingredients')
        assert 'name="remove_ingredient"' not in html
        submit(finder_action='add', ingredient='apple')
        html, _ = submit(finder_action='clear-finder')
        assert 'name="remove_ingredient"' not in html
        try:
            client.open(base, b'csrf=wrong&finder_action=add&ingredient=apple', timeout=3)
        except HTTPError as error:
            assert error.code == 403
        else:
            raise AssertionError('Invalid CSRF was not rejected')
    finally:
        server.terminate()
        server.wait(timeout=5)
print('Recipe form: 12 individual additions, deduplication, validation, remove, clear, CSRF and private result URLs passed.')

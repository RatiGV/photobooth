#!/usr/bin/env python3
"""Smart Academy Photo Booth - local print helper.

Runs in the Linux container of the booth device (ChromeOS "Linux development environment").
The booth page sends the finished JPG to http://localhost:9180/print and this helper prints it
with CUPS (`lp`) on the USB printer, so no print dialog appears.

Usage:
  python3 pb_print_agent.py --printer EpsonL386 --token SECRET --origin https://smartacademy.ge
  python3 pb_print_agent.py --install --printer EpsonL386 --token SECRET --origin https://smartacademy.ge
Only Python 3 standard library and the `lp` / `lpstat` commands are needed.
"""
import argparse
import hmac
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlparse, parse_qs

VERSION = "1.2"
QUALITIES = ("high", "normal", "draft")
MAX_BYTES = 25 * 1024 * 1024
CFG = {}


def printer_state():
    try:
        out = subprocess.run(["lpstat", "-p", CFG["printer"]], capture_output=True, text=True, timeout=5)
        text = (out.stdout or out.stderr).strip()
        if out.returncode != 0:
            return False, text or "printer not found"
        return ("disabled" not in text), text
    except Exception as exc:  # lpstat missing, CUPS not running, ...
        return False, str(exc)


class Handler(BaseHTTPRequestHandler):
    server_version = "PBPrintAgent/" + VERSION

    def log_message(self, fmt, *args):
        sys.stderr.write("[pb-print] " + (fmt % args) + "\n")

    def origin_ok(self):
        origin = self.headers.get("Origin")
        return origin is None or origin in CFG["origins"]

    def send_json(self, code, data):
        body = json.dumps(data).encode()
        self.send_response(code)
        origin = self.headers.get("Origin")
        if origin and origin in CFG["origins"]:
            self.send_header("Access-Control-Allow-Origin", origin)
            self.send_header("Vary", "Origin")
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.send_header("Cache-Control", "no-store")
        self.end_headers()
        self.wfile.write(body)

    def do_OPTIONS(self):  # CORS + Private/Local Network Access preflight
        self.send_response(204 if self.origin_ok() else 403)
        origin = self.headers.get("Origin")
        if origin and origin in CFG["origins"]:
            self.send_header("Access-Control-Allow-Origin", origin)
            self.send_header("Vary", "Origin")
            self.send_header("Access-Control-Allow-Methods", "GET, POST, OPTIONS")
            self.send_header("Access-Control-Allow-Headers", "Content-Type, X-PB-Token")
            self.send_header("Access-Control-Allow-Private-Network", "true")
            self.send_header("Access-Control-Max-Age", "600")
        self.send_header("Content-Length", "0")
        self.end_headers()

    def do_GET(self):
        if urlparse(self.path).path != "/status":
            return self.send_json(404, {"ok": False, "error": "not_found"})
        if not self.origin_ok():
            return self.send_json(403, {"ok": False, "error": "origin"})
        ready, detail = printer_state()
        self.send_json(200, {"ok": True, "version": VERSION, "printer": CFG["printer"], "ready": ready, "detail": detail[:300]})

    def save_file(self, url, data):
        # Save a photo/GIF on the device (no browser download popup). Folder: <save-dir>/<event>/<name>
        q = parse_qs(url.query)
        name = re.sub(r"[^A-Za-z0-9._-]", "", q.get("name", [""])[0])[:80]
        event = re.sub(r"[^a-z0-9-]", "", q.get("event", ["booth"])[0].lower())[:64] or "booth"
        if not re.fullmatch(r"[A-Za-z0-9_-]+\.(jpg|gif)", name or ""):
            return self.send_json(400, {"ok": False, "error": "name"})
        if not (data.startswith(b"\xff\xd8") or data.startswith(b"GIF8")):
            return self.send_json(415, {"ok": False, "error": "type"})
        folder = os.path.join(CFG["save_dir"], event)
        try:
            os.makedirs(folder, exist_ok=True)
            with open(os.path.join(folder, name), "wb") as fh:
                fh.write(data)
        except OSError as exc:
            return self.send_json(500, {"ok": False, "error": "write", "detail": str(exc)[:300]})
        self.send_json(200, {"ok": True, "path": os.path.join(folder, name)})

    def do_POST(self):
        url = urlparse(self.path)
        if url.path not in ("/print", "/save"):
            return self.send_json(404, {"ok": False, "error": "not_found"})
        if not self.origin_ok():
            return self.send_json(403, {"ok": False, "error": "origin"})
        if not hmac.compare_digest(self.headers.get("X-PB-Token", ""), CFG["token"]):
            return self.send_json(401, {"ok": False, "error": "token"})
        length = int(self.headers.get("Content-Length") or 0)
        if length <= 0 or length > MAX_BYTES:
            return self.send_json(413, {"ok": False, "error": "size"})
        data = self.rfile.read(length)
        if url.path == "/save":
            return self.save_file(url, data)
        if not data.startswith(b"\xff\xd8"):
            return self.send_json(415, {"ok": False, "error": "jpeg_only"})
        try:
            copies = max(1, min(5, int(parse_qs(url.query).get("copies", ["1"])[0])))
        except ValueError:
            copies = 1
        # print quality chosen in the admin: maps to the driver's MediaType, e.g. PMPHOTO_HIGH / _NORMAL / _DRAFT
        quality = parse_qs(url.query).get("quality", [""])[0].lower()
        extra = ["-o", "MediaType=" + CFG["media_prefix"] + quality.upper()] if quality in QUALITIES and CFG["media_prefix"] else []
        fd, path = tempfile.mkstemp(prefix="pb-", suffix=".jpg")
        try:
            with os.fdopen(fd, "wb") as fh:
                fh.write(data)
            cmd = ["lp", "-d", CFG["printer"], "-n", str(copies), "-t", "Photo Booth"] + CFG["lp_options"] + extra + [path]
            out = subprocess.run(cmd, capture_output=True, text=True, timeout=30)
            if out.returncode != 0:
                return self.send_json(502, {"ok": False, "error": "lp_failed", "detail": (out.stderr or out.stdout).strip()[:300]})
            job = re.search(r"request id is (\S+)", out.stdout or "")
            self.send_json(200, {"ok": True, "job": job.group(1) if job else None, "copies": copies})
        except Exception as exc:
            self.send_json(500, {"ok": False, "error": "exception", "detail": str(exc)[:300]})
        finally:
            try:
                os.unlink(path)
            except OSError:
                pass


def install(args):
    """Install as a systemd user service that starts with the Linux container."""
    script = os.path.abspath(__file__)
    target_dir = os.path.expanduser("~/.local/share/pb-print-agent")
    os.makedirs(target_dir, exist_ok=True)
    target = os.path.join(target_dir, "pb_print_agent.py")
    if script != target:
        shutil.copyfile(script, target)
    opts = " ".join("--lp-option '%s'" % o for o in args.lp_option)
    origins = " ".join("--origin '%s'" % o for o in args.origin)
    unit = f"""[Unit]
Description=Smart Academy Photo Booth print helper
After=network.target

[Service]
ExecStart=/usr/bin/python3 {target} --host {args.host} --port {args.port} --printer '{args.printer}' --token '{args.token}' --media-prefix '{args.media_prefix}' --save-dir '{args.save_dir}' {origins} {opts}
Restart=always
RestartSec=3

[Install]
WantedBy=default.target
"""
    unit_dir = os.path.expanduser("~/.config/systemd/user")
    os.makedirs(unit_dir, exist_ok=True)
    with open(os.path.join(unit_dir, "pb-print-agent.service"), "w") as fh:
        fh.write(unit)
    for cmd in (["systemctl", "--user", "daemon-reload"], ["systemctl", "--user", "enable", "--now", "pb-print-agent.service"], ["systemctl", "--user", "restart", "pb-print-agent.service"]):
        subprocess.run(cmd, check=True)
    print("Installed and started: systemctl --user status pb-print-agent")
    print("Test in Chrome: http://localhost:%d/status" % args.port)


def main():
    p = argparse.ArgumentParser(description="Photo booth local print helper")
    p.add_argument("--printer", required=True, help="CUPS printer name, see: lpstat -p")
    p.add_argument("--token", required=True, help="same token as in the booth admin")
    p.add_argument("--origin", action="append", default=[], help="allowed site, e.g. https://smartacademy.ge (repeatable)")
    p.add_argument("--host", default="0.0.0.0")
    p.add_argument("--port", type=int, default=9180)
    p.add_argument("--lp-option", action="append", default=[], help="extra lp option, e.g. media=... (repeatable)")
    p.add_argument("--save-dir", default="~/PhotoBooth", help="folder for saved photos (ChromeOS Files: Linux files)")
    p.add_argument("--media-prefix", default="PMPHOTO_", help="MediaType prefix for the quality setting (Epson photo paper: PMPHOTO_), empty to ignore quality")
    p.add_argument("--install", action="store_true", help="install as a service that starts automatically")
    args = p.parse_args()
    if not args.origin:
        p.error("at least one --origin is required")
    if len(args.token) < 16:
        p.error("token must be at least 16 characters (copy it from the admin panel)")
    if args.install:
        return install(args)
    lp_options = []
    for o in args.lp_option:
        lp_options += ["-o", o]
    CFG.update(printer=args.printer, token=args.token, origins=set(o.rstrip("/") for o in args.origin), lp_options=lp_options, media_prefix=re.sub(r"[^A-Za-z0-9_]", "", args.media_prefix), save_dir=os.path.expanduser(args.save_dir))
    srv = ThreadingHTTPServer((args.host, args.port), Handler)
    print(f"Photo booth print helper {VERSION} on http://localhost:{args.port} -> printer {args.printer}", flush=True)
    srv.serve_forever()


if __name__ == "__main__":
    main()

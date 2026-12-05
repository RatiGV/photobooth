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

VERSION = "1.5"
QUALITIES = ("high", "normal", "draft")
MAX_BYTES = 25 * 1024 * 1024
CFG = {}


def media_choices():
    # MediaType values the printer driver offers, e.g. {"PMPHOTO_HIGH", "PMPHOTO_NORMAL", ...}
    try:
        out = subprocess.run(["lpoptions", "-p", CFG["printer"], "-l"], capture_output=True, text=True, timeout=5).stdout
        for line in out.splitlines():
            if line.startswith("MediaType"):
                return {c.lstrip("*") for c in line.split(":", 1)[1].split()}
    except Exception:
        pass
    return set()


def media_for(quality):
    # admin quality -> driver MediaType; a level the printer lacks falls back (draft -> normal -> high)
    if quality not in QUALITIES or not CFG["media_prefix"]:
        return None
    choices = media_choices()
    order = QUALITIES[QUALITIES.index(quality):] + tuple(reversed(QUALITIES[:QUALITIES.index(quality)]))
    for q in (quality, "normal", "high") if quality == "draft" else order:
        name = CFG["media_prefix"] + q.upper()
        if not choices or name in choices:
            return name
    return None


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
        media = media_for(quality)
        extra = ["-o", "MediaType=" + media] if media else []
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


START_SH = r"""#!/bin/bash
# Smart Academy Photo Booth: start the print helper, check the printer, open the booth.
# Created by: pb_print_agent.py --install   (ChromeOS Launcher: "Photo Booth")
DIR="$HOME/.local/share/pb-print-agent"
PORT=__PORT__
PRINTER=__PRINTER__
BOOTH_URL=__BOOTH_URL__
RUN=(__RUN__)
status() { curl -s --max-time 2 "http://localhost:$PORT/status"; }
# Started from the Launcher there is no window: log to a file and report through a ChromeOS notification.
TTY=1; [ -t 1 ] || { TTY=0; exec >"$DIR/start.log" 2>&1; }
note() { echo "$1"; [ "$TTY" = 1 ] || notify-send -a "Photo Booth" "Photo Booth" "$1" >/dev/null 2>&1; }
open_booth() { [ -n "$BOOTH_URL" ] || return 0; (garcon-url-handler "$BOOTH_URL" || xdg-open "$BOOTH_URL") >/dev/null 2>&1 & }
echo "Photo Booth: ირთვება... $(date)"
sudo systemctl start cups >/dev/null 2>&1
sudo cupsenable "$PRINTER" >/dev/null 2>&1
sudo cupsaccept "$PRINTER" >/dev/null 2>&1
systemctl --user daemon-reload >/dev/null 2>&1
systemctl --user restart pb-print-agent >/dev/null 2>&1
OK=""
for i in $(seq 1 10); do OK=$(status) && [ -n "$OK" ] && break; OK=""; sleep 1; done
if [ -z "$OK" ]; then
  # service manager not available: run the helper directly in the background
  pkill -f "pb-print-agent/pb_print_agent.py" >/dev/null 2>&1
  setsid nohup "${RUN[@]}" >"$DIR/agent.log" 2>&1 < /dev/null &
  for i in $(seq 1 10); do OK=$(status) && [ -n "$OK" ] && break; OK=""; sleep 1; done
fi
echo
if [ -z "$OK" ]; then
  note "❌ ბეჭდვის დამხმარე ვერ ჩაირთო. ბეჭდვა დიალოგით მოხდება."
  tail -n 15 "$DIR/agent.log" 2>/dev/null
  open_booth
  [ "$TTY" = 1 ] && { echo; read -r -p "დააჭირე Enter-ს დასახურად..." _; }
  exit 1
fi
if echo "$OK" | grep -q '"ready": true'; then
  note "✅ პრინტერი მზადაა ($PRINTER)"
else
  note "⚠️ პრინტერი არ არის მზად: შეამოწმე, რომ Epson ჩართულია და Settings → Linux → USB devices-ში ჩართულია."
  echo "$OK"
fi
echo "ბუთი იხსნება Chrome-ში..."
open_booth
[ "$TTY" = 1 ] && { echo; echo "ეს ფანჯარა 5 წამში დაიხურება."; sleep 5; }
sleep 2
"""

DESKTOP = """[Desktop Entry]
Type=Application
Name=Photo Booth
Comment=Start the photo booth printer helper and open the booth
Exec=bash {start}
Icon=printer
Terminal=false
Categories=Utility;
"""


def install(args):
    """Install the helper: auto-start service, a start script and a ChromeOS Launcher app ("Photo Booth")."""
    import shlex
    script = os.path.abspath(__file__)
    target_dir = os.path.expanduser("~/.local/share/pb-print-agent")
    os.makedirs(target_dir, exist_ok=True)
    target = os.path.join(target_dir, "pb_print_agent.py")
    if script != target:
        shutil.copyfile(script, target)
    run = ["/usr/bin/python3", target, "--host", args.host, "--port", str(args.port), "--printer", args.printer, "--token", args.token, "--media-prefix", args.media_prefix, "--save-dir", args.save_dir]
    for o in args.origin:
        run += ["--origin", o]
    for o in args.lp_option:
        run += ["--lp-option", o]
    unit = "[Unit]\nDescription=Smart Academy Photo Booth print helper\nAfter=network.target\n\n[Service]\nExecStart=" + " ".join(shlex.quote(a) for a in run) + "\nRestart=always\nRestartSec=3\n\n[Install]\nWantedBy=default.target\n"
    unit_dir = os.path.expanduser("~/.config/systemd/user")
    os.makedirs(unit_dir, exist_ok=True)
    with open(os.path.join(unit_dir, "pb-print-agent.service"), "w") as fh:
        fh.write(unit)
    start = os.path.join(target_dir, "start.sh")
    body = (START_SH.replace("__PORT__", str(args.port)).replace("__PRINTER__", shlex.quote(args.printer))
            .replace("__BOOTH_URL__", shlex.quote(args.booth_url or "")).replace("__RUN__", " ".join(shlex.quote(a) for a in run)))
    with open(start, "w") as fh:
        fh.write(body)
    os.chmod(start, 0o755)
    app_dir = os.path.expanduser("~/.local/share/applications")
    os.makedirs(app_dir, exist_ok=True)
    with open(os.path.join(app_dir, "photobooth.desktop"), "w") as fh:
        fh.write(DESKTOP.format(start=start))
    for cmd in (["systemctl", "--user", "daemon-reload"], ["systemctl", "--user", "enable", "pb-print-agent.service"], ["sudo", "-n", "apt-get", "install", "-y", "-qq", "libnotify-bin"]):
        try:
            subprocess.run(cmd, capture_output=True, timeout=180)
        except Exception:
            pass
    print("Installed. Starting...")
    subprocess.run(["bash", start])
    print("After every restart tap the Photo Booth app (penguin icon) in the Launcher; pin it to the shelf.")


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
    p.add_argument("--booth-url", default="", help="booth page opened by the Photo Booth launcher app")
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

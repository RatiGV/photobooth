#!/bin/bash
# Smart Academy Photo Booth: install Epson's ESC/P-R 2 Linux driver and add an Epson L8100 (also L8050, L8160,
# L8180, L18050) connected by USB. Run in the ChromeOS Linux Terminal:
#   curl -fsSL https://smartacademy.ge/photobooth/tools/print-agent/setup-l8100.sh -o setup-l8100.sh && bash setup-l8100.sh
set -e
MODEL="${1:-L8100}"
NAME="Epson${MODEL}"
VER=1.2.44
URL="https://download-center.epson.com/f/module/9d94d78a-8f8c-44da-adbb-4b9026bcf218/epson-inkjet-printer-escpr2-$VER-1.tar.gz"
SHA=cc938c00bd02618757b643891cd8a28d52f9539c9865874a3cdca379ebb85cd5
PATCH_URL="https://smartacademy.ge/photobooth/tools/print-agent/escpr2-x86_64.patch"
WORK="$HOME/.cache/escpr2-build"
echo "== 1/5 build tools"
sudo apt-get update -qq
sudo apt-get install -y -qq build-essential autoconf automake libtool libcups2-dev libcupsimage2-dev cups ghostscript curl >/dev/null
# installed = CUPS already lists a driver for this exact model (FORCE=1 rebuilds anyway)
if [ "${FORCE:-0}" = 1 ] || ! sudo lpinfo -m 2>/dev/null | grep -qi "${MODEL}[ _]Series"; then
  echo "== 2/5 download Epson driver $VER"
  rm -rf "$WORK" && mkdir -p "$WORK" && cd "$WORK"
  curl --user-agent Firefox -fL --retry 3 -o driver.tar.gz "$URL"
  echo "$SHA  driver.tar.gz" | sha256sum -c -
  curl -fsSL -o fix.patch "$PATCH_URL"
  echo "== 3/5 build (a few minutes)"
  mkdir src && tar xzf driver.tar.gz -C src
  # the download may contain the source tarball inside: unpack until the source folder appears
  while [ -z "$(find src -maxdepth 2 \( -name configure.ac -o -name configure \) | head -1)" ]; do
    inner=$(find src -name '*.tar.gz' | head -1); [ -n "$inner" ] || { echo "source not found"; exit 1; }
    tar xzf "$inner" -C src && rm -f "$inner"
  done
  cd "$(dirname "$(find src -maxdepth 2 \( -name configure.ac -o -name configure \) | head -1)")"
  patch -p1 -N < "$WORK/fix.patch" || true
  autoreconf -f -i >/dev/null 2>&1
  ./configure --prefix=/usr --with-cupsfilterdir=/usr/lib/cups/filter --with-cupsppddir=/usr/share/ppd >/dev/null
  make -s >/dev/null
  sudo make -s install >/dev/null
  sudo systemctl restart cups 2>/dev/null || sudo service cups restart
  sleep 2
else
  echo "== 2-3/5 driver already installed"
fi
echo "== 4/5 add printer $NAME"
URI=$(sudo lpinfo -v | grep -o "usb://EPSON/${MODEL}[^ ]*" | head -1)
PPD=$(sudo lpinfo -m | grep -i "${MODEL}" | grep -i escpr2 | head -1 | cut -d' ' -f1)
[ -n "$PPD" ] || PPD=$(sudo lpinfo -m | grep -i "${MODEL}" | head -1 | cut -d' ' -f1)
if [ -z "$URI" ]; then echo "Printer not found on USB: turn it on, connect USB and enable it in Settings > Linux > USB devices, then run again."; exit 1; fi
if [ -z "$PPD" ]; then echo "Driver for $MODEL not found after install."; exit 1; fi
sudo lpadmin -p "$NAME" -E -v "$URI" -m "$PPD" 2>&1 | grep -v deprecated || true
sudo lpadmin -d "$NAME"
lpstat -p "$NAME"
echo "== 5/5 paper options (send this list to set 9x13 borderless photo paper)"
lpoptions -p "$NAME" -l | grep -iE "PageSize|MediaType|Quality|Borderless|Color|Ink" || lpoptions -p "$NAME" -l
echo
echo "Done. Printer name: $NAME"

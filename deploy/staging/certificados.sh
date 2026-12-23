#!/usr/bin/env bash
# HTTPS de staging: una CA propia que solo puede firmar para 192.168.0.12 y el certificado del sitio.
# Se corre en la Raspberry, como root:
#
#   sudo /var/www/condo-staging/deploy/staging/certificados.sh            # crea lo que falte o renueva si vence en 30 días
#   sudo /var/www/condo-staging/deploy/staging/certificados.sh --renovar  # renueva el del sitio ya
#
# - La CA (10 años) se crea una sola vez. Su clave queda en /etc/condo-staging/tls, solo para root, y
#   nunca sale de la Raspberry. Por sus restricciones de nombre (nameConstraints) no sirve para otra
#   IP ni para ningún dominio real, aunque se instale en un equipo.
# - El certificado del sitio dura 397 días. Renovarlo no obliga a reinstalar nada en los equipos:
#   confían en la CA.
# - El certificado raíz (público) se copia a /var/www/condo-staging-ca, de donde lo sirve Nginx en
#   http://192.168.0.12:8080/condo-staging-ca.crt para instalarlo en la PC y los celulares de prueba.
set -euo pipefail
umask 077

IP=192.168.0.12
DIR=/etc/condo-staging/tls
PUBLIC=/var/www/condo-staging-ca

[[ $EUID -eq 0 ]] || { echo "Correlo con sudo." >&2; exit 1; }
mkdir -p "$DIR"
chmod 700 "$DIR"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT

if [[ ! -f "$DIR/ca.key" ]]; then
    echo "==> CA nueva"
    openssl req -x509 -new -newkey ec -pkeyopt ec_paramgen_curve:P-256 -nodes -sha256 -days 3650 \
        -keyout "$DIR/ca.key" -out "$DIR/ca.crt" \
        -subj "/O=condo-sass staging/CN=condo-sass staging CA" \
        -addext "basicConstraints=critical,CA:TRUE,pathlen:0" \
        -addext "keyUsage=critical,keyCertSign,cRLSign" \
        -addext "subjectKeyIdentifier=hash" \
        -addext "nameConstraints=critical,permitted;IP:$IP/255.255.255.255,permitted;DNS:.invalid"
    renovar=1
else
    renovar=0
fi

if [[ "${1:-}" == "--renovar" || ! -f "$DIR/staging.crt" ]] || ! openssl x509 -checkend $((30 * 86400)) -noout -in "$DIR/staging.crt" >/dev/null; then
    renovar=1
fi

if [[ $renovar -eq 1 ]]; then
    echo "==> Certificado del sitio"
    cat > "$tmp/ext.cnf" <<EXT
basicConstraints=critical,CA:FALSE
keyUsage=critical,digitalSignature
extendedKeyUsage=serverAuth
subjectAltName=IP:$IP
subjectKeyIdentifier=hash
authorityKeyIdentifier=keyid
EXT
    openssl req -new -newkey ec -pkeyopt ec_paramgen_curve:P-256 -nodes -sha256 \
        -keyout "$tmp/staging.key" -out "$tmp/staging.csr" -subj "/O=condo-sass staging/CN=condo-sass staging"
    openssl x509 -req -sha256 -days 397 -in "$tmp/staging.csr" -CA "$DIR/ca.crt" -CAkey "$DIR/ca.key" \
        -set_serial "0x$(openssl rand -hex 16)" -extfile "$tmp/ext.cnf" -out "$tmp/staging.crt"
    openssl verify -CAfile "$DIR/ca.crt" "$tmp/staging.crt"
    install -m 600 "$tmp/staging.key" "$DIR/staging.key"
    install -m 644 "$tmp/staging.crt" "$DIR/staging.crt"
    if systemctl is-active --quiet nginx && nginx -t 2>/dev/null; then
        systemctl reload nginx
    fi
fi

mkdir -p "$PUBLIC"
install -m 644 "$DIR/ca.crt" "$PUBLIC/condo-staging-ca.crt"
chmod 755 "$PUBLIC"

echo "==> Listo"
echo "Sitio vence: $(openssl x509 -enddate -noout -in "$DIR/staging.crt" | cut -d= -f2)"
echo "Huella SHA-256 de la CA (comparala al instalarla): $(openssl x509 -fingerprint -sha256 -noout -in "$DIR/ca.crt" | cut -d= -f2)"

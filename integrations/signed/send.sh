#!/usr/bin/env bash
# Called by the server adapters. stdin = token, origin, then exact JSON bytes.
set +x
set -euo pipefail
umask 077
export LC_ALL=C
case "$1" in
# __ROUTES__
  *) exit 2 ;;
esac
IFS= read -r key
IFS= read -r origin
[[ $key =~ ^[a-zA-Z0-9_-]+$ && $origin =~ ^https://[a-zA-Z0-9.-]+(:[0-9]+)?/?$ ]] || exit 2
path=/api/v1/events
tmp=$(mktemp -d)
trap 'rm -f "$tmp"/{body,msg,sig,pub,pq,headers}; rmdir "$tmp"' EXIT
cat > "$tmp/body"
test -s "$tmp/body"
printf 'Authorization: Bearer %s\nContent-Type: application/json\n' "$key" > "$tmp/headers"
sha() { openssl dgst -sha256 -r | cut -d' ' -f1; }
raw() {
  openssl pkey -in "$1" -passin pass: -pubout -outform DER > "$tmp/pub"
  test "$(wc -c < "$tmp/pub")" -eq "$2"
  tail -c "$3" "$tmp/pub"
}
tls=()
if [[ $mode == strict || $mode == hybrid_strict ]]; then
  tls=(--cert "$dir/client.crt" --key "$dir/client.key")
fi
if [[ $mode != standard ]]; then
  ts=$(date +%s)
  nonce=$(openssl rand -hex 16)
  token_hash=$(printf %s "$key" | sha)
  body_hash=$(sha < "$tmp/body")
  hybrid=false
  if [[ $mode == hybrid || $mode == hybrid_strict ]]; then
    hybrid=true
    ed=$(raw "$dir/ed.pem" 44 32 | od -An -v -tx1 | tr -d ' \n')
    pq=$(raw "$dir/ml.pem" 1974 1952 | sha)
    printf 'logivelle-hybrid-v1\n%s\n%s\n' "$ed" "$pq" > "$tmp/msg"
  fi
  printf 'logivelle-v1\nPOST\n%s\napplication/json\n%s\n%s\n%s\n%s' \
    "$path" "$token_hash" "$ts" "$nonce" "$body_hash" >> "$tmp/msg"
  sign() { openssl pkeyutl -sign -rawin -inkey "$1" -passin pass: -in "$tmp/msg"; }
  sign "$dir/ed.pem" > "$tmp/sig"
  sig=$(od -An -v -tx1 "$tmp/sig" | tr -d ' \n')
  printf 'X-Logivelle-Time: %s\nX-Logivelle-Nonce: %s\nX-Logivelle-Signature: %s\n' \
    "$ts" "$nonce" "$sig" >> "$tmp/headers"
  if $hybrid; then
    pq_sig=$(sign "$dir/ml.pem" | openssl base64 -A)
    printf 'X-Logivelle-MLDSA65: %s\n' "$pq_sig" >> "$tmp/headers"
  fi
fi
status=$(curl -q -sS --proto '=https' --max-time 5 --connect-timeout 2 \
  -o /dev/null -w '%{http_code}' -H "@$tmp/headers" "${tls[@]}" \
  --data-binary "@$tmp/body" "${origin%/}$path")
echo "HTTP $status"
test "$status" = 201

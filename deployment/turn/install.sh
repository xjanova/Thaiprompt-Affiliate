#!/bin/bash
# ติดตั้ง coturn สำหรับสายโทรในออเดอร์บน VM รีเลย์ (Ubuntu, apt install coturn nftables มาก่อน)
#
#   PUBLIC_IP=... VM_IP=... FORWARDER_IP=... OWN_NET=a.b.c.0/24 REALM=... sudo -E ./install.sh
#
# รันซ้ำได้: ความลับร่วมสร้างครั้งแรกครั้งเดียว เก็บที่ /etc/turn/secret (root อ่านได้คนเดียว)
# สคริปต์นี้ไม่เปิดพอร์ต firewall ใดๆ ดูขั้นตอนเปิดพอร์ตใน docs/order-call-relay-setup.md
set -euo pipefail
cd "$(dirname "$0")"

: "${PUBLIC_IP:?}" "${VM_IP:?}" "${FORWARDER_IP:?}" "${OWN_NET:?}" "${REALM:?}"
TURN_PORT=${TURN_PORT:-3478}
RELAY_MIN=${RELAY_MIN:-20000}
RELAY_MAX=${RELAY_MAX:-21999}
[[ $OWN_NET =~ ^([0-9]+\.[0-9]+\.[0-9]+)\.0/24$ ]] || { echo "OWN_NET ต้องเป็น a.b.c.0/24" >&2; exit 1; }
OWN_BASE=${BASH_REMATCH[1]}

install -d -m 755 /etc/turn
[ -s /etc/turn/secret ] || (umask 077; openssl rand -hex 32 > /etc/turn/secret)

render() {
    sed -e "s|__PUBLIC_IP__|$PUBLIC_IP|g" -e "s|__VM_IP__|$VM_IP|g" -e "s|__FORWARDER_IP__|$FORWARDER_IP|g" \
        -e "s|__OWN_NET_FIRST__|$OWN_BASE.0|g" -e "s|__OWN_NET_LAST__|$OWN_BASE.255|g" -e "s|__OWN_NET__|$OWN_NET|g" \
        -e "s|__TURN_PORT__|$TURN_PORT|g" -e "s|__RELAY_MIN__|$RELAY_MIN|g" -e "s|__RELAY_MAX__|$RELAY_MAX|g" \
        -e "s|__REALM__|$REALM|g" "$1"
}

tmp=$(mktemp); trap 'rm -f "$tmp"' EXIT
render turn-guard.nft.template > "$tmp"
nft -c -f "$tmp"
install -m 644 "$tmp" /etc/turn/turn-guard.nft
render turnserver.conf.template | SECRET=$(cat /etc/turn/secret) perl -pe 's/__SECRET__/$ENV{SECRET}/' > "$tmp"
if grep -q '__[A-Z_]*__$' "$tmp"; then echo "ยังมีค่าที่ไม่ได้แทน" >&2; exit 1; fi
install -m 640 -o root -g turnserver "$tmp" /etc/turnserver.conf

install -m 644 turn-guard.service /etc/systemd/system/turn-guard.service
install -D -m 644 coturn-override.conf /etc/systemd/system/coturn.service.d/override.conf
systemctl daemon-reload
systemctl enable turn-guard coturn
systemctl restart turn-guard
systemctl restart coturn
sleep 1
systemctl is-active turn-guard coturn

#!/bin/bash
# Disposable GitHub runner. Only the loopback SSH port is forwarded to the VM.
set -euo pipefail
umask 077
suite=$1 profile=$2 scenario=${3:-normal}
case "$scenario:$profile" in
  normal:*|reconnect:debian-base|completed:debian-base|resume:debian-base|certbot:debian-base) ;;
  *) exit 2 ;;
esac
[[ "$CANDIDATE" =~ ^[0-9a-f]{40}$ && "$CANDIDATE" == "$(git rev-parse HEAD)" ]]
case "$suite" in
  trixie)
    major=13
    image_hash=5edd7292735159fc16780bd3a4316e35a3efd1cfd0bf4f8696ebb59142c764d793a4b274bbae704c7cf63b8de8dc8bff03ac8ec2c4f6e1d5e7bd0d13607afb9b
    ;;
  bookworm)
    major=12
    image_hash=b2d62a18c4b9101f7c554b23488933d8bd7dffcfc5c0da3126b541601381bab4cd63fd12c75b25dd1cd3fbbcc43a98f796815daedd8f0e73c96e504c047292ab
    ;;
  *) exit 2 ;;
esac
[[ "$profile" == strict || "$profile" == debian-base ]]
dir=$(mktemp -d)
cleanup() {
  if [[ -n "${vm:-}" ]]; then kill "$vm" 2>/dev/null || true; wait "$vm" || true; fi
  rm -rf -- "$dir"
}
trap cleanup EXIT
version=1.0.0-rc.${CANDIDATE:0:7}
name=nexvary-cx-$version-$suite-amd64.tar.gz
bootstrap=bootstrap-$version-$suite-amd64.sh
archive="candidate/rehearsal/$name"
# Authenticate the transferred bytes before opening the archive. The test
# signing key digest travels through the caller, outside the artifact.
bash scripts/native/delivery.sh verify candidate "$CANDIDATE" "$suite" "${TEST_PUBLIC_KEY_SHA256:?}"
read -r digest _ < "$archive.sha256"
tar -xOzf "$archive" "nexvary-cx-$version/installer/RELEASE" | cmp -s - <(printf '%s\n' "$CANDIDATE")
tar -xOzf "$archive" "nexvary-cx-$version/installer/native-public.pem" | cmp -s - candidate/test-public.pem
tar -xOzf "$archive" "nexvary-cx-$version/TEST-ONLY" | cmp -s - <(echo 'INTERNAL TEST KEY. DO NOT PUBLISH.')
echo "suite=$suite profile=$profile commit=$CANDIDATE sha256=$digest"
mkdir "$dir/lab" "$dir/lab/www"
cp "$archive" "$dir/lab/www/"
cp scripts/qa-debian-vm/{guest.sh,probe.py} "$dir/lab/"
cp "candidate/rehearsal/$bootstrap" "$dir/lab/www/bootstrap.sh"
cd "$dir"
if [[ "$scenario" == certbot ]]; then
  curl --disable -fsSL --retry 3 --proto '=https' --proto-redir '=https' \
    https://github.com/letsencrypt/pebble/releases/download/v2.10.3/pebble-linux-amd64.tar.gz -o pebble.tar.gz
  echo '7e33cf3e426b67e9e647c44e8cc91683caa8ab331f7a99e5e27fcee291c4c7e2  pebble.tar.gz' | sha256sum -c --strict
  tar -xOzf pebble.tar.gz pebble-linux-amd64/linux/amd64/pebble > lab/pebble
  chmod 0700 lab/pebble
  cp "$OLDPWD/scripts/qa-debian-vm/pebble.sh" lab/
fi
sha256sum lab/www/bootstrap.sh | tee lab/bootstrap.sha256
build=20261209-2687
curl -fsSL --retry 3 --proto '=https' --proto-redir '=https' \
  "https://cloud.debian.org/images/cloud/$suite/$build/debian-$major-genericcloud-amd64-$build.qcow2" -o base.qcow2
printf '%s  base.qcow2\n' "$image_hash" | sha512sum -c --strict
qemu-img create -q -f qcow2 -F qcow2 -b base.qcow2 guest.qcow2 60G
ssh-keygen -q -t ed25519 -N '' -f key
printf '#cloud-config\nssh_authorized_keys:\n  - %s\nssh_pwauth: false\n' "$(<key.pub)" > user-data
printf 'instance-id: cx-isolated\nlocal-hostname: cx-isolated\n' > meta-data
cloud-localds seed.img user-data meta-data
qemu-system-x86_64 -enable-kvm -cpu host -smp 2 -m 2048 -display none -monitor none \
  -serial file:serial.log -drive file=guest.qcow2,if=virtio,format=qcow2 \
  -drive file=seed.img,if=virtio,format=raw,readonly=on \
  -nic user,model=virtio-net-pci,hostfwd=tcp:127.0.0.1:2239-:22 &
vm=$!
connection=(-o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new -o BatchMode=yes
  -o UserKnownHostsFile="$dir/known" -o ConnectTimeout=5 -o ServerAliveInterval=10
  -i key -p 2239 debian@127.0.0.1)
remote() {
  ssh "${connection[@]}" "$@"
}
boot() {
  local old=$1 current
  for _ in {1..75}; do
    kill -0 "$vm"
    if current=$(remote 'cat /proc/sys/kernel/random/boot_id' 2>/dev/null) &&
       [[ -n "$current" && "$old" != "$current" ]]; then
      remote 'sudo cloud-init status --wait >/dev/null'
      echo "boot_id=$current"
      return 0
    fi
    sleep 2
  done
  echo 'VM boot or SSH failed' >&2
  return 1
}
boot first
tar cf - lab | remote 'sudo tar -C /root -xf -'
if [[ "$scenario" == normal ]]; then
  remote "sudo bash /root/lab/guest.sh install $major $profile $CANDIDATE"
elif [[ "$scenario" == resume || "$scenario" == certbot ]]; then
  remote "sudo bash /root/lab/guest.sh $scenario $major $profile $CANDIDATE"
else
  remote "sudo bash /root/lab/guest.sh prepare $major $profile $CANDIDATE"
  # Sever only the SSH client. Discard the PTY entirely, even on unexpected success.
  ssh -tt "${connection[@]}" sudo nexvary install --domain=pbx.nexvary.test \
    --https=existing-cert --profile=debian-base --smtp-host=mail.example.test </dev/null >/dev/null 2>&1 &
  client=$!
  remote "sudo python3 /root/lab/probe.py concurrent $profile"
  kill -KILL "$client"
  status=0
  wait "$client" 2>/dev/null || status=$?
  [[ "$status" == 137 ]]
  echo "PASS cut SSH client during real package installation"
  remote "sudo bash /root/lab/guest.sh $scenario $major $profile $CANDIDATE"
fi
before=$(remote 'cat /proc/sys/kernel/random/boot_id')
remote 'sudo systemctl reboot --no-block'
boot "$before"
remote "sudo bash /root/lab/guest.sh verify $major $profile $CANDIDATE"

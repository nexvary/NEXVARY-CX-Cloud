#!/bin/bash
# Disposable GitHub runner. Only the loopback SSH port is forwarded to the VM.
set -euo pipefail
umask 077
suite=$1 profile=$2
[[ "$CANDIDATE" == ac9b8b04f733d4baeebe85abbf1f698bab229f6f ]]
case "$suite" in
  trixie)
    major=13
    image_hash=5edd7292735159fc16780bd3a4316e35a3efd1cfd0bf4f8696ebb59142c764d793a4b274bbae704c7cf63b8de8dc8bff03ac8ec2c4f6e1d5e7bd0d13607afb9b
    digest=b9b8c6839c73952e8cb4fc2c09423e03e04b27f28c18a8cebe812a60165bf081 ;;
  bookworm)
    major=12
    image_hash=b2d62a18c4b9101f7c554b23488933d8bd7dffcfc5c0da3126b541601381bab4cd63fd12c75b25dd1cd3fbbcc43a98f796815daedd8f0e73c96e504c047292ab
    digest=2070945d40406ccd4cc7b4d04c510f50df296f817592a5157228304050239ef6 ;;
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
name=nexvary-cx-$version.tar.gz
archive="candidate/rehearsal/$name"
printf '%s  %s\n' "$digest" "$archive" | sha256sum -c --strict
echo "suite=$suite profile=$profile commit=$CANDIDATE sha256=$digest"
mkdir "$dir/lab" "$dir/lab/www"
cp "$archive" "$dir/lab/www/"
cp scripts/qa-debian-vm/{guest.sh,probe.py} "$dir/lab/"
# Use the generator and bootstrap template inside the pinned archive.
tar -xzf "$archive" -C "$dir" --strip-components=1 "nexvary-cx-$version/installer"
cmp -s "$dir/installer/RELEASE" <(printf '%s\n' "$CANDIDATE")
bash "$dir/installer/generate-bootstrap.sh" "$version" "$CANDIDATE" "$digest" \
  "https://pbx.nexvary.test:8443/$name" > "$dir/lab/www/bootstrap.sh"
cd "$dir"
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
remote() {
  ssh -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new -o BatchMode=yes \
    -o UserKnownHostsFile="$dir/known" -o ConnectTimeout=5 -o ServerAliveInterval=10 \
    -i key -p 2239 debian@127.0.0.1 "$@"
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
remote "sudo bash /root/lab/guest.sh install $major $profile $CANDIDATE"
before=$(remote 'cat /proc/sys/kernel/random/boot_id')
remote 'sudo systemctl reboot --no-block'
boot "$before"
remote "sudo bash /root/lab/guest.sh verify $major $profile $CANDIDATE"

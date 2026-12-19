#!/bin/bash
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"
lab=docs/engineering/update17/lab
revision=0717ac55152df18f09052137c556361c4172a480
base=$(docker build -q scripts/managed-web-lab)
image=$(printf 'FROM %s\nRUN apt-get update && apt-get install -y --no-install-recommends ghostscript\n' "$base" | docker build -q -)
container=$(docker run -d --network none --user 65534:65534 --memory 512m --cpus 1 --pids-limit 100 --cap-drop ALL --security-opt no-new-privileges --read-only --tmpfs /tmp:rw,exec,size=192m --tmpfs /work:rw,exec,mode=1777,size=350m -w /work -e APP_ENV=testing -e DB_HOST=/tmp -e DB_USERNAME=nobody -e DB_DATABASE=render_test -e DB_CONNECTION=pgsql "$image" sleep 300)
trap 'docker rm -f "$container" >/dev/null' EXIT
git archive "$revision" | docker exec -i "$container" tar xf -
tar cf - vendor | docker exec -i "$container" tar xf -
docker exec -i "$container" sh -c 'cat >tests/Feature/RenderWitnessTest.php' <"$lab/render.pest"
python3 - <<'PY' | docker exec -i "$container" tar -C /tmp -xf -
from PIL import Image, ImageDraw
import io,tarfile,sys
with tarfile.open(fileobj=sys.stdout.buffer,mode='w|') as tar:
    for name,n in [('valid',2), ('long',51), ('broken',0), ('oversized',0)]:
        data=io.BytesIO()
        if n:
            im=Image.new('RGB',(400,400),'white')
            ImageDraw.Draw(im).rectangle((40,40,320,320),fill='black')
            im.save(data,'PDF',save_all=True,append_images=[im]*(n-1))
        else:
            data.write(b'%PDF-'+(b'0'*4194305 if name=='oversized' else b'bad'))
        info=tarfile.TarInfo(name+'.pdf')
        info.size=data.tell()
        data.seek(0)
        tar.addfile(info,data)
PY
docker exec -i "$container" bash -se <<'SH2'
export PATH=/usr/lib/postgresql/17/bin:$PATH
initdb -D /tmp/db --auth-local=trust --auth-host=reject --locale=C.UTF-8 >/dev/null
pg_ctl -D /tmp/db -o "-k /tmp -c listen_addresses=''" -l /tmp/log start
createdb -h /tmp render_test
mkdir -p bootstrap/cache storage/framework/{sessions,cache/data,views} storage/logs
echo "APP_KEY=base64:$(openssl rand -base64 32)" >.env
php vendor/bin/pest tests/Feature/RenderWitnessTest.php --colors=never
SH2

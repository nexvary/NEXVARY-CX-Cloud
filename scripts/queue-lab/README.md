# Native queue distribution checks

Run `bash scripts/queue-lab/run.sh` from a Linux amd64 checkout with Docker, Bash and the locked Composer development dependencies installed. The runner exports the current Git HEAD and copies the local vendor and lab directories. It uses the managed web lab's Debian image and pinned FreeSWITCH image. Only the image build and pulls need external network access.

The runner creates a fresh PostgreSQL cluster and shares a disposable configuration volume with FreeSWITCH. Both containers use the same isolated loopback network. No host ports are published. The exit trap removes the containers and volume.

- The controller creates a queue, rejects a duplicate extension, signs an agent in and out, changes the extension and membership, verifies the new tier, disables and restores the queue, then deletes it.
- The CX provisioner publishes each strategy. A loopback caller dials 3291 through the generated tenant dialplan. The lab routes callback contacts to two local SIP destinations on a second Sofia profile. The switch must show a single connected agent whose channel UUID matches the caller's bridge. Ring-all must offer both agents before one answers.
- With two agents, the 16 sequential calls cover eight strategies and a six-second wrap-up comparison against the same top-down queue policy with zero wrap-up. The random strategy checks one eligible selection. It cannot establish a statistical distribution.
- With both agents signed out, the live snapshot must show one waiting caller. The oldest wait must match the switch join epoch. After the agents return, the snapshot must show one active call, then zero after hangup.

The probe exercises real mod_callcenter and SIP signaling. It does not test registration, media quality, physical devices, capacity, or a carrier. The existing SIP registration and FIFO suites cover separate paths.

Use `bash scripts/queue-lab/run.sh contact-center` for the Update 15 cases. For each of 2, 5 and 10 agents, the probe checks paused availability, one waiting slot, full rejection, no-agent timeout, recovery and two concurrent SIP bridges to distinct agent UUIDs. It does not place carrier calls.

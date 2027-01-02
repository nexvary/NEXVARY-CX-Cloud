"""Check that Docker and the native installer share the reviewed source pins."""
from pathlib import Path
import re
import unittest


ROOT = Path(__file__).resolve().parents[2]
DOCKER = ROOT / "docker/freeswitch"
DOCKERFILE = (DOCKER / "Dockerfile").read_text()
INSTALLER = (ROOT / "installer/lib/freeswitch.sh").read_text()


class SourcePins(unittest.TestCase):
    def native_pin(self, name):
        return re.search(rf"NX_FS_{name}='([^']+)'", INSTALLER)[1]

    def test_archives_are_content_verified_and_match_native_revisions(self):
        sources = re.findall(
            r"^ADD --checksum=sha256:([a-f0-9]{64}) "
            r"https://codeload.github.com/([\w-]+/[\w-]+)/tar.gz/([a-f0-9]{40}) ",
            DOCKERFILE,
            re.M,
        )
        self.assertEqual(len(sources), 3)
        self.assertEqual(DOCKERFILE.count("codeload.github.com/"), len(sources))
        pins = {repo: (digest, revision) for digest, repo, revision in sources}
        for component in ("spandsp", "sofia-sip"):
            name = {"spandsp": "SPANDSP", "sofia-sip": "SOFIA"}[component]
            self.assertEqual(
                pins[f"freeswitch/{component}"],
                (self.native_pin(f"{name}_SHA256"), self.native_pin(f"{name}_REVISION")),
            )
        self.assertEqual(pins["signalwire/freeswitch"][1], self.native_pin("SOURCE_REVISION"))
        self.assertNotRegex(DOCKERFILE, r"\bgit\s+(clone|fetch)\b")
        bases = re.findall(r"^FROM (\S+)", DOCKERFILE, re.M)
        self.assertEqual(len(bases), 3)
        for base in bases:
            self.assertRegex(base, r"@sha256:[a-f0-9]{64}$")

    def test_build_prefetches_both_sound_packs_by_digest(self):
        sounds = re.findall(r"^ADD --checksum=sha256:([a-f0-9]{64}) "
                            r"https://files.freeswitch.org/(freeswitch-sounds-[^ ]+) ",
                            DOCKERFILE, re.M)
        expected = [
            (re.search(r"NX_FS_VOICE_SHA256='([a-f0-9]{64})'", INSTALLER)[1],
             re.search(r"NX_FS_VOICE_ARCHIVE='([^']+)'", INSTALLER)[1]),
            (re.search(r"NX_FS_MOH_SHA256='([a-f0-9]{64})'", INSTALLER)[1],
             re.search(r"NX_FS_MOH_ARCHIVE='([^']+)'", INSTALLER)[1]),
        ]
        self.assertEqual(sounds, expected)
        self.assertIn("FS_SOUNDS_DIR=/tmp/freeswitch-sounds make sounds-install moh-install", DOCKERFILE)

    def test_native_patches_match_the_docker_build(self):
        patch = "freeswitch-pgsql-chunked-rows.patch"
        context_rules = (DOCKER / ".dockerignore").read_text().splitlines()
        self.assertIn("!patches/local-audio-hold.patch", context_rules)
        self.assertIn(f"!patches/{patch}", context_rules)
        self.assertEqual((DOCKER / "patches" / patch).read_bytes(),
                         (ROOT / "installer/patches" / patch).read_bytes())
        vm = "patches/voicemail-frame-budget.patch"
        self.assertIn("!" + vm, context_rules)
        self.assertEqual((DOCKER / vm).read_bytes(), (ROOT / "installer" / vm).read_bytes())
        for patched in ("PATCHED_IVR_SHA256", "PATCHED_VM_SHA256", "PATCHED_MEDIA_SHA256", "PATCHED_PGSQL_SHA256"):
            self.assertIn(self.native_pin(patched), DOCKERFILE)


if __name__ == "__main__":
    unittest.main()

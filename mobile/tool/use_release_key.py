"""CI helper: sign the release APK with the fixed release key instead of the debug key.

Run from mobile/ after `flutter create`. The key file path and password come from the environment
(ANDROID_KEYSTORE_PATH, ANDROID_KEYSTORE_PASSWORD), set by the workflow from the repo secrets.
The key itself is never in the repo.
"""
import pathlib
import sys

GRADLE = pathlib.Path("android/app/build.gradle.kts")

SIGNING = '''    signingConfigs {
        create("release") {
            storeFile = file(System.getenv("ANDROID_KEYSTORE_PATH"))
            storePassword = System.getenv("ANDROID_KEYSTORE_PASSWORD")
            keyAlias = "btcbot"
            keyPassword = System.getenv("ANDROID_KEYSTORE_PASSWORD")
            storeType = "pkcs12"
        }
    }

    buildTypes {'''


def main() -> None:
    if not GRADLE.exists():
        sys.exit(f"{GRADLE} not found (did the Flutter template change?)")
    s = GRADLE.read_text()
    if "    buildTypes {" not in s or 'signingConfigs.getByName("debug")' not in s:
        sys.exit(f"Unexpected layout in {GRADLE}; release signing not set up")
    s = s.replace("    buildTypes {", SIGNING, 1)
    s = s.replace('signingConfigs.getByName("debug")', 'signingConfigs.getByName("release")')
    GRADLE.write_text(s)
    print("Release signing configured")


if __name__ == "__main__":
    main()

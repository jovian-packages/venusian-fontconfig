# Security Policy

## Supported versions

Venusian is pre-1.0. No 0.x release receives security fixes or advisories; fixes land in the
next release line. Security support starts with 1.0.

| Version | Security fixes |
|---------|----------------|
| < 1.0   | No             |

## Reporting a vulnerability

Please don't open a public issue for a security problem.

Report it privately through GitHub: the **Report a vulnerability** button on this repository's
**Security** tab. If that isn't available, email **info@projectsaturnstudios.com**.

Include what you found, the affected version, and steps to reproduce. Reports are read and
weighed for the release line in development; before 1.0 there is no response-time commitment.

## Security model

- Family names from a `FontRequest` go to fontconfig through ext-fontconfig, escaped for fontconfig's name syntax (`\`, `-`, `,`, `:`), so a name cannot add a property to the pattern.
- The file paths answered are fontconfig's. Fontconfig reads its configuration (`FONTCONFIG_FILE`, or the system's `fonts.conf`) and the font files it names; whoever controls that configuration controls which files are answered.
- The files and directories of `typography.files`, and a file `describe()` is handed, are added to fontconfig's fonts: fontconfig reads them as it reads its own. They come from the application, never from the text being set.
- Before a directory of `typography.files` is added, the catalog reads fontconfig's cache of it and of its subdirectories and loads a rule that accepts every file in them, so the configuration's rules that reject fonts do not apply to those files; the paths are XML-escaped in the rule. A directory holding a file whose path is not UTF-8 has each of its files added alone, which fontconfig reads with no rule. Faces the configuration finds in its own directories are accepted or rejected as it says.
- This package opens no font file itself and writes nothing. Fontconfig may write its own cache where its configuration says.

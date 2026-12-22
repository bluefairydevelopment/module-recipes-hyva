# Changelog of this repository's own tooling

Nothing here ships: `scripts/` and `Test/` are left out of the package.

## 2026-12-21

- The scripts that upload a tree to the test server and start the browser tests check more, and
  `scripts/tests/test-pw-verify-upload.sh` shows each check refusing: an upload folder that starts with `-` or has a
  `.` or `..` segment, a file the upload's record does not name, an untracked or ignored spec, and a run folder that is
  already used. The run folder is created only after `npm ci` succeeds.

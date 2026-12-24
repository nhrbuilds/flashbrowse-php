# Changelog

All notable changes to this package are recorded here. The package is versioned
with the native release it pins, so a package version and a native version are
the same number.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the versions follow [Semantic Versioning](https://semver.org/spec/v2.0.0.html).
The native release this package drives is recorded in `pins/native.json`, and a
change of that pin is a package change of its own.

## 1.14.1 - 2026-12-24

Pins native flashbrowse v1.14.1, which fixes Firefox on Windows failing to start
its content processes, because the child's standard output pipe was drained into a
NUL handle instead of being read. It also carries the shared fixture server's
accept loop, Firefox's standard error on a navigate timeout, the release tag gate
and the CI queueing.

### Changed

- The pinned release moves to v1.14.1. No client surface changes: the CLI surface
  is still 18 global flags and 10 commands, the tool surface is still 25 tools on
  protocol 2025-06-18, and the conformance contract is still 41 cases. The
  generated files differ from 1.14.0 only in the version string they record.
- The suite is unchanged at 903 cases.

## 1.14.0 - 2026-12-23

Pins native flashbrowse v1.14.0, so the package version and the native version
are the same number again. Composer derives the version from the tag, and the
pinned release lives in `pins/native.json` with the shipped copy beside the
source.

This release carries the review fixes from the two passes below, and adds one
flag the native release introduced.

### Added

- `allowLinkLocal` on `ClientOptions`, which renders `--allow-link-local=true`
  or `=false` and nothing when it is null, alongside `noSandbox` and
  `allowFile`. The native release refuses a link-local or cloud metadata address
  from the MCP server unless this is set: the instance metadata service answers
  on a link-local address with the instance's credentials, so an agent reading a
  hostile page cannot be pointed at it.
- The generated surface (`spec/cli-flags.json` and its Markdown) now names 18
  global flags, regenerated from the 1.14.0 binary.

### Changed

- The dist still holds the pin: `.gitattributes` keeps `tests/`, `spec/`,
  `tools/` and `scripts/` out of the archive, and `pins/` and
  `src/Resources/native.json` stay in it.

### Fixed

- The composed package no longer ships a 28 MB Chrome core dump. The file was
  tracked at the repository root and travelled in every Composer dist, so every
  `composer require` downloaded it into `vendor/nhrbuilds/flashbrowse/core`. It
  is removed from the tree and ignored, and no history was rewritten.
- The incoming MCP line limit is checked on a complete line before that line is
  returned. The limit was only checked while a line was still being assembled,
  so one 64 KiB read could carry a line past the limit and hand it back.
- A session id is no longer wedged for the life of the process by a record this
  client cannot read. The reservation the failed `open` took is restored, so the
  file the error tells the caller to remove can then be closed and reopened
  through the client itself.
- The Linux glibc probe reads the version out of the C library file when `ldd`
  is not on `PATH`, and reports "could not be read" separately from "no glibc".
  A minimal or distroless container that has glibc but no `ldd` was told it had
  none, and install refused the archive that host can run.
- A bare `binaryPath` (a name with no directory in it) is resolved on the `PATH`
  the child runs with, which is the client's environment map overlaid on this
  process's environment. It was resolved on this process's own `PATH`, so a
  binary installed only in the client's environment was reported missing.

### Changed

- The README no longer quotes a fixed assertion total: the number moves with the
  two network switches and with a conditional assertion or two, so it is
  described rather than stated.

### Fixed (second pass)

- An MCP write has a deadline. `fwrite` on the server's standard input blocks
  once the pipe is full, so a server that stopped reading parked the client for
  as long as the server lived and the documented request timeout never fired.
  Standard input is non-blocking now and the write waits on `stream_select`
  against the request deadline, reporting a timeout that names the method and the
  bytes still unsent.
- Descendants are signalled before the child, for SIGTERM and SIGKILL alike, and
  a descendant that ignores SIGTERM is killed on the clock after the child has
  exited and reparented it. `ChildProcess::signal` and `kill` reach the whole
  tree a caller owns, so a stopped MCP server no longer leaves its browser.
- `textOnly` and `fullRender` together are refused before the spawn, as the native
  parser refuses them, instead of becoming an argv the binary rejects with exit 2.
- The version announced to the MCP server is read from the pin rather than
  repeated as a constant.
- `Exec` ends a probe that outlives its deadline instead of closing its pipes and
  waiting for it: the guard tested the list it had just emptied.

### Changed

- The suite is 903 cases, which the README accounts for.

## 1.13.0 - 2026-12-20

The first release of `nhrbuilds/flashbrowse`, pinning native flashbrowse
v1.13.0.

The package was developed before this release as `nhrbuilds/flashbrowse-client`,
inside a repository that held several clients. Nothing was published under that
name, so this is the first and only name on Packagist: `composer require
nhrbuilds/flashbrowse`. The package now sits at the root of its own repository,
with its source, tests, spec files, pin and pin tools beside it.

### Added

- The client: typed calls for `open`, `act`, `dump`, `bench`, `setup`, `doctor`,
  `stats`, `update` and `close`, a pass-through `run`, a `spawn` that hands back
  the process, and options that keep unset apart from empty, zero and false.
- An MCP stdio client written against the protocol itself: a revision chain from
  2025-06-18 down, cursor paging, a line limit in both directions, separate
  request, initialize and shutdown timeouts, and a stderr drain in the same wait
  loop.
- Verified binary resolution: a configured path, the managed copy re-hashed
  before every run, `PATH`, and the pinned archive, whose length and SHA-256 are
  checked while it streams and whose executable is hashed again. Tar and zip
  readers over zlib, so neither `ext-zip` nor `PharData` is needed.
- Persistent session records with a restamped lock, theft of a dead process's
  lock, and an attached tab closed over the DevTools endpoint.
- `bin/flashbrowse-php`, a pass-through to the native CLI that returns the
  child's exit code.
- The shipped pin at `src/Resources/native.json`, and `pins/native.json` at the
  root as its source of truth.
- `spec/cli-flags.json`, `spec/tool-surface.json` and `spec/conformance.json`
  with the tools that regenerate and verify them.
- CI on PHP 8.3 and on the 8.2 floor, with PSR-12, `composer validate --strict`,
  the pin gate and the surface gate.

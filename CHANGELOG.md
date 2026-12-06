# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Core: `animate_interval` render option (`RenderOptions::$animateInterval`, `withAnimateInterval()`, `animate_interval` in `merge()` and Twig) and `--animate-interval` option of `d2:render`: a diagram with steps, scenarios or layers is rendered as one animated SVG showing each board for that many milliseconds. It requires d2 v0.10.0 or later, which writes animated diagrams to stdout, and only renders to SVG: combining it with PNG or PDF throws an `InvalidArgumentException`. Kroki ignores it, with a warning. The option comes last in CLI arguments, so cache keys of other diagrams do not change.
- The README diagram is now animated step by step, and rendered by the bundle itself with `composer readme-diagram`.

### Changed

- Bundle: `d2:download` installs d2 [v0.10.1](https://github.com/d2lang/d2/releases/tag/v0.10.1) by default (`d2.binary.version`); d2 v0.9.0 and v0.10.0 are still supported. Check your diagrams when upgrading d2: `annotation` is now a reserved keyword (quote a shape named `"annotation"`), gradient angles follow CSS, and the underscore names (`sql_table`, `theme-id`…) are deprecated: d2 warns about them, which does not make a render fail. Set `d2.binary.version: v0.10.0` to stay on the previous version.
- Security: the source check of untrusted diagrams rejects the `src` keyword, as the image shapes of d2 v0.10.1 (`shape: image; shape.src: /path`) embed server images and download URLs like icons. A shape named `src` must be quoted (`"src": Source`). The "Rendering untrusted D2 sources" page covers d2 v0.10.1, including the new image shapes and annotations, and `--allow-local-files=false` also stops image shapes from reading local files.

### Fixed

- Core: when d2 is killed by a signal (e.g. by the OOM killer, or a crash), `BinaryRenderer` throws a `RenderException` ("D2 was terminated by signal 9.") instead of a `BinaryNotFoundException` saying the binary was not found. A `ChainRenderer` therefore no longer falls back to the next renderer in that case.

## [0.7.0] - 2026-11-29

0.7 hardens the bundle for production (diagrams written by users, cache stampedes, rendering timeouts, optional dependencies), installs [d2 v0.10.0](https://github.com/d2lang/d2/releases/tag/v0.10.0) by default, and is the last minor release before 1.0, which will freeze the public API under the [backward compatibility policy](https://github.com/aymericcucherousset/d2-symfony#backward-compatibility). Please try it on a real project and [open an issue](https://github.com/aymericcucherousset/d2-symfony/issues/new) for anything that should change before then: names, configuration, defaults, missing features or rough edges.

Upgrading from 0.6:

- run `composer require symfony/http-client` if you use `d2:download` or Kroki: it is no longer installed with the bundle;
- move `d2.binary_path`, `d2.binary_version` and `d2.install_dir` under `d2.binary` (`path`, `version`, `install_dir`);
- set `d2.timeout: 60` if diagrams rendered during web requests need more than the new 10-second default;
- run `bin/console d2:download` to install d2 v0.10.0, and check your diagrams with it: unquoted keywords ignore their case, and `dagre` and `elk` lay out at most 1,024 objects per graph. Set `d2.binary.version: v0.9.0` to stay on the previous version.

### Added

- Security: `untrusted` render option for diagrams written by users (`{{ comment|d2({ untrusted: true }) }}`, `RenderOptions::$untrusted`, `withUntrusted()`, `untrusted` in `merge()`), and the `d2.defaults.untrusted` and `d2.markdown.untrusted` bundle options. An untrusted source is checked when its `Diagram` is created, before any renderer or cache: imports (`@file`), which read `.d2` files on the server, and the `icon` (embeds any server file in the SVG, or downloads a URL: SSRF), `link` (`javascript:` URLs are kept), `class` and `constraint` (written in the SVG without escaping) keywords throw an `UnsafeSourceException` giving the line. The `d2` filter, the `{% d2 %}` tag, `d2_file()` and Markdown code blocks also reject the SVG of an untrusted source when it contains scripts, event handlers or URLs other than http(s) and mailto. The option is not a d2 option: it is not part of `toArray()`, CLI arguments and cache keys. The new "Rendering untrusted D2 sources" documentation page lists what d2 v0.9.0 does with each feature ([#69](https://github.com/aymericcucherousset/d2-symfony/issues/69)).
- Core: `UnsafeSourceException`, an `InvalidArgumentException` implementing `D2Exception`, with `getD2Line()`.
- Core: `CachedRenderer` protects against cache stampedes with pools implementing Symfony Cache Contracts (`CacheInterface`, like `cache.d2` and every symfony/cache pool): on a cold cache, concurrent requests rendering the same diagram run d2 once, the others wait for it and read the cached document; `d2 --version` too. Other PSR-6 pools are used as before. The lock is local to each server, and Symfony Cache does not lock in the CLI SAPI ([#70](https://github.com/aymericcucherousset/d2-symfony/issues/70)).
- Core: `BinaryRenderer` renders untrusted diagrams with `--allow-local-files=false` when d2 is v0.10.0 or later: d2 then refuses imports and local images itself, behind the source check of `Diagram`. The version is read with `d2 --version` once per renderer, only for untrusted diagrams; older or unknown versions are called as before.
- Backward compatibility policy in the README: what the SemVer promise of 1.0 covers and does not cover, and how features are deprecated. The release process is documented, and a Release workflow publishes the GitHub release of a pushed `vX.Y.Z` tag with the notes of its CHANGELOG section, then closes its milestone ([#30](https://github.com/aymericcucherousset/d2-symfony/issues/30)).
- Documentation in `docs/` (reStructuredText, the format of symfony.com/bundles): installation, usage, full configuration reference, guides (caching and production, Kroki, Markdown, PNG/PDF and emails) and troubleshooting. The README now gives an overview and links to it ([#29](https://github.com/aymericcucherousset/d2-symfony/issues/29)).

### Changed

- **BC break** — `symfony/console`, `symfony/http-client`, `symfony/http-client-contracts`, `ext-phar` and `ext-zlib` are no longer required: they are suggested, and only needed by the commands (console), `d2:download` (HTTP client, phar and zlib) and the Kroki renderer (HTTP client). Install `symfony/http-client` to keep using `d2:download` or Kroki. The `d2:download` and `d2:render` commands are registered only with symfony/console; `d2:download` reports the missing dependencies before downloading anything, configuring the `kroki` renderer without symfony/http-client fails when the container is built, and the "binary not found" error stops suggesting `d2:download` without the console. A "Minimal install" CI job tests the bundle with its required dependencies only (local binary and Twig) ([#72](https://github.com/aymericcucherousset/d2-symfony/issues/72)).
- Bundle: the default `d2.timeout` is lowered from 60 to 10 seconds, as a render holds the web request waiting for it. The new `d2.console_timeout` option (default 60 seconds) applies instead in the console (`cli` and `phpdbg` SAPIs): `d2:render`, `cache:warmup` pre-rendering and workers. The renderers choose their timeout when they are created, so one container serves both. Set `d2.timeout: 60` to keep the previous limit for web requests ([#71](https://github.com/aymericcucherousset/d2-symfony/issues/71)).
- **BC break** — Bundle: the local binary options moved under `d2.binary`, like the Kroki ones under `d2.kroki`: `binary_path` is now `binary.path`, `binary_version` is `binary.version` and `install_dir` is `binary.install_dir`. The old options are rejected with a message giving their new name ([#27](https://github.com/aymericcucherousset/d2-symfony/issues/27)).
- Classes that are not meant to be used directly are marked `@internal`: console commands, the `Downloader` namespace, the Twig integration classes and `D2CodeBlockRenderer`. The public API is `Core` (renderers, `Diagram`, `RenderOptions`, enums and exceptions), `D2SymfonyBundle`, `D2CommonMarkExtension`, the bundle configuration, the `d2.renderer` service and the Twig filters, function and tag ([#27](https://github.com/aymericcucherousset/d2-symfony/issues/27)).
- Bundle: `d2:download` installs d2 [v0.10.0](https://github.com/d2lang/d2/releases/tag/v0.10.0) by default (`d2.binary.version`), downloaded from the new `d2lang/d2` repository. d2 v0.9.0 is still supported. Check your diagrams when upgrading d2: unquoted keywords ignore their case (quote a shape named `"STYLE"`), `dagre` and `elk` lay out at most 1,024 objects per graph, and `tala` is built in (no plugin needed). The "Rendering untrusted D2 sources" page now covers both versions: v0.10.0 rejects `javascript:` links and non-image icons, escapes class names and SQL constraints and refuses private network addresses for remote icons, but the `untrusted` option keeps rejecting every feature, as the bundle may run an older d2 or Kroki. The source check rejects keywords in any case.

## [0.6.0] - 2026-11-28

### Added

- Markdown: `D2CommonMarkExtension` for league/commonmark renders ```` ```d2 ```` fenced code blocks to inline SVG with any `Renderer`; other code blocks are left unchanged and D2 errors give the Markdown line. With league/commonmark installed, the bundle registers it as `d2.commonmark.extension` (autowirable) for the `|markdown_to_html` Twig filter of twig/extra-bundle, with the configured renderer, cache and `d2.defaults` ([#26](https://github.com/aymericcucherousset/d2-symfony/issues/26)).
- Twig: `{{ d2_file('diagrams/architecture.d2', { theme: 200 }) }}` renders a `.d2` file with the same options as `|d2`. Paths are relative to the new `d2.twig.root_dir` option (default `%kernel.project_dir%`); only `.d2` files inside it are accepted, so absolute paths, `../` and symbolic links leading outside of it are rejected. The file is read on each render and cached by content, so edits are picked up without clearing the cache ([#25](https://github.com/aymericcucherousset/d2-symfony/issues/25)).
- Core: `Format` enum (`Svg`, `Png`, `Pdf`, with `mimeType()`) and the `format` render option (`RenderOptions::$format`, `withFormat()`, `format` in `merge()`), passed to d2 as `--stdout-format`. `BinaryRenderer` renders PNG and PDF; the SVG format is not part of `toArray()` and CLI arguments, so cache keys of existing diagrams are unchanged ([#24](https://github.com/aymericcucherousset/d2-symfony/issues/24)).
- Core: `UnsupportedFormatException`, a `RendererUnavailableException` thrown by `KrokiRenderer` for formats other than SVG, so a `ChainRenderer` falls back to the next renderer.
- Twig: `|d2_data_uri` filter returning a base64 `data:` URI, PNG by default (`format` option: `svg`, `png` or `pdf`), for HTML-to-PDF generators and emails.
- `d2:render --format=svg|png|pdf`; without it, the format is taken from the extension of `--output`.
- Web Profiler: PNG diagrams are previewed with their media type; PDF documents are listed without a preview.

### Changed

- `|d2` and `{% d2 %}` throw an `InvalidArgumentException` when the options ask for another format than SVG, instead of printing a binary document in the page.
- `d2:render` writes the diagram to stdout even with `--quiet`, and refuses to print a PNG or PDF document to an interactive terminal.

## [0.5.0] - 2026-11-28

### Added

- Bundle: Web Profiler panel (`kernel.debug` and profiler enabled only): previews of the rendered SVG with their collapsible D2 source, render count and duration, cache hits and misses, renderer used and chain fallbacks, plus a toolbar item and Stopwatch events in the `d2` category ([#21](https://github.com/aymericcucherousset/d2-symfony/issues/21)).
- `bin/console d2:render <input> [-o output.svg]` renders a D2 file (or stdin with `-`) to SVG with the configured renderer and cache; the SVG is written to stdout by default. `--theme`, `--dark-theme`, `--layout`, `--pad`, `--scale`, `--sketch`/`--no-sketch` and `--center`/`--no-center` override `d2.defaults`, and D2 syntax errors are reported as `file:line:column: message` ([#22](https://github.com/aymericcucherousset/d2-symfony/issues/22)).
- Core: `Layout` enum (`Dagre`, `Elk`, `Tala`) and `Theme` enum covering every official d2 theme (`isDark()`); `RenderOptions` accepts them as well as raw IDs and names ([#23](https://github.com/aymericcucherousset/d2-symfony/issues/23)).
- Core: `RenderOptions` supports `darkTheme` (`--dark-theme`), `center`, `scale` and the `fontRegular`, `fontItalic`, `fontBold` and `fontSemibold` .ttf files, with `withDarkTheme()`, `withCenter()`, `withScale()` and `withFonts()`; option names are `dark_theme`, `center`, `scale` and `font_*` in Twig and `merge()`. Kroki receives `dark_theme` and `scale`.
- Bundle: `d2.defaults.dark_theme`, `center`, `scale`, `font_regular`, `font_italic`, `font_bold` and `font_semibold`; theme IDs and layout engines are validated when the container is built, and PHP configuration accepts the enums.

### Changed

- `RenderOptions::$theme`, `$darkTheme` and `$layout` are now `Theme` and `Layout` enums, and only official theme IDs and the `dagre`, `elk` and `tala` layout engines are accepted (any lowercase name was accepted before). `toArray()` returns their IDs and names, so cache keys of existing diagrams are unchanged.

## [0.4.0] - 2026-11-28

### Added

- Core: `KrokiRenderer` renders diagrams over HTTP with a Kroki server (`POST /d2/svg`, configurable base URL and timeout). The `theme`, `layout`, `pad` and `sketch` options are sent as `Kroki-Diagram-Options-*` headers, and unsupported options are logged as warnings through an optional PSR-3 logger. Network errors and server errors (HTTP 5xx) throw a `RemoteUnavailableException`; D2 errors throw a `RenderException`.
- Core: `RenderOptions::toArray()` returns the options that differ from the d2 defaults.
- Core: `ChainRenderer` tries renderers in order and moves to the next one only when a renderer is unavailable; when none is available it throws `NoRendererAvailableException` (`getFailures()`).
- Core: `RendererUnavailableException` interface, implemented by `BinaryNotFoundException`, `RemoteUnavailableException` and `NoRendererAvailableException`.
- Bundle: `d2.renderer` (`binary`, `kroki` or `chain`), `d2.chain` (default `[binary, kroki]`), `d2.kroki.base_url` and `d2.kroki.http_client`. The selected renderer is available as `d2.renderer.inner`, and the Kroki renderer logs on the `d2` channel.

### Changed

- Deptrac (`deptrac.yaml`, `composer deptrac`, dedicated CI job) enforces that `src/Core` depends only on `symfony/process`, `symfony/http-client-contracts`, `psr/cache` and `psr/log`, and never on the bundle code.
- `psr/log` and `symfony/http-client-contracts` are now required.

## [0.3.0] - 2026-11-27

### Added

- `bin/console d2:download` (`--force`) downloads the d2 binary for the current platform (Linux, macOS, Windows × amd64, arm64) from the terrastruct/d2 GitHub releases, verifies its SHA-256 checksum against the published `SHA256SUMS` and installs it in `var/d2/<version>/`.
- `Downloader\Platform` (OS and architecture detection, release asset names) and `Downloader\BinaryDownloader`; `UnsupportedPlatformException`, `DownloadException` and `ChecksumMismatchException` implement `D2Exception`.
- Bundle: `d2.binary_version` (pinned to `v0.9.0`, the version tested in CI) and `d2.install_dir` (default `%kernel.project_dir%/var/d2`).
- Core: `BinaryRenderer` accepts a list of candidate binaries tried in order, and a hint shown when none is found; `BinaryNotFoundException::getCandidates()`.

### Changed

- `d2.binary_path` now defaults to `null`: the binary installed by `d2:download` is used, then `d2` from the `PATH` (as before). An explicit `binary_path` takes precedence.
- The "binary not found" error suggests running `bin/console d2:download`.
- `symfony/http-client` and `symfony/console` are now required.

## [0.2.0] - 2026-11-26

### Added

- Core: `CachedRenderer`, a decorator caching rendered SVG in any PSR-6 pool; the key covers the source, the options and the engine version, and failed renders are never cached.
- Core: `VersionAwareRenderer` interface; `BinaryRenderer::getVersion()` runs `d2 --version` once per instance.
- Core: readable D2 errors: `RenderException::getD2Line()`, `getD2Column()` and `getD2Errors()` parse the location reported by d2, and the message reads `D2 syntax error at line 2, column 4: …`.
- Bundle: `d2.cache.enabled` (default `true`) and `d2.cache.pool` (default `cache.d2`, created automatically with FrameworkBundle); `d2.renderer` now points to the cached renderer.
- Twig: `{% d2 %}…{% endd2 %}` tag with optional options (`{% d2 with { theme: 200 } %}`); Twig variables and tags are supported in the body and not HTML-escaped.
- Twig: errors in a `{% d2 %}` tag point to the template line of the faulty D2 line.
- Twig: `{% d2 %}` tags with a constant body and options are pre-rendered when templates are compiled (and so during `cache:warmup`); configurable with `d2.twig.prerender_static` (default: enabled when `kernel.debug` is false).

### Changed

- Rendered SVG is now cached by default; set `d2.cache: false` to render on every call as in 0.1.
- `RenderException` messages for located D2 errors now read `D2 syntax error at line L, column C: …`; the raw d2 output is still available through `getD2Error()`.
- Twig 3.21 or later is required for the Twig integration (`conflict` with `twig/twig <3.21`).

## [0.1.0] - 2026-11-25

### Added

- Initial package structure: `composer.json` (`symfony-bundle`, PHP >= 8.2, Symfony 6.4 / 7.4 / 8.x), `src/Core`, `src/Bundle`, `tests/`.
- MIT license, `.gitattributes`, `.editorconfig`, `.gitignore`.
- GitHub Actions CI: PHPUnit (PHP 8.2 lowest/highest deps, PHP 8.5), PHPStan at max level (with `phpstan-symfony` and `phpstan-phpunit`), PHP-CS-Fixer (`@Symfony`, `@Symfony:risky`), d2 binary installed for integration tests.
- README with CI badges.
- Core: immutable `Diagram` (non-empty D2 source + options) and `RenderOptions` (`theme`, `layout`, `pad`, `sketch`) value objects, with `toCliArguments()` and `fingerprint()` for cache keys.
- Core: `Renderer` port (`render(Diagram): string`, returns SVG) and exception hierarchy: `D2Exception` marker interface implemented by `RenderException` (keeps the raw D2 error), `BinaryNotFoundException` and `InvalidArgumentException` (now thrown by `Diagram` and `RenderOptions`).
- Core: `BinaryRenderer`, rendering through the local `d2` binary with `symfony/process` (source on stdin, SVG on stdout, no temporary file), configurable binary path and timeout; failures raise `RenderException` with the raw stderr, a missing or non-executable binary raises `BinaryNotFoundException`.
- Bundle: `d2` configuration (`binary_path`, `timeout`, `defaults.theme|layout|pad|sketch`, validated with the core rules), `BinaryRenderer` registered as `d2.renderer.binary` behind the `d2.renderer` alias and the `Renderer` autowiring alias, default options exposed as the `d2.default_options` service.
- Core: `RenderOptions::merge(array)` to override options from arrays (unknown keys and wrong types rejected, `null` resets to the d2 default).
- Twig: `|d2` filter (`{{ source|d2({ theme: 200, sketch: true }) }}`) rendering inline SVG through a lazily loaded runtime, using `d2.defaults` as base options; registered when Twig is installed.
- README quick start: installation, configuration reference, Twig and PHP usage, errors, roadmap, and a diagram rendered by the bundle.

### Changed

- The bundle class is now `Aymericcucherousset\D2Symfony\D2SymfonyBundle` at the package root, so Symfony Flex registers it automatically.

### Fixed

- `D2Bundle::getPath()` now returns the package root instead of `src/`.

[Unreleased]: https://github.com/aymericcucherousset/d2-symfony/compare/v0.7.0...HEAD
[0.7.0]: https://github.com/aymericcucherousset/d2-symfony/compare/v0.6.0...v0.7.0
[0.6.0]: https://github.com/aymericcucherousset/d2-symfony/compare/v0.5.0...v0.6.0
[0.5.0]: https://github.com/aymericcucherousset/d2-symfony/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/aymericcucherousset/d2-symfony/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/aymericcucherousset/d2-symfony/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/aymericcucherousset/d2-symfony/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/aymericcucherousset/d2-symfony/releases/tag/v0.1.0

# D2 Symfony

[![CI](https://github.com/aymericcucherousset/d2-symfony/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/aymericcucherousset/d2-symfony/actions/workflows/ci.yml)
[![PHP Version](https://img.shields.io/badge/php-%3E%3D8.2-8892BF.svg)](composer.json)
[![PHPStan](https://img.shields.io/badge/PHPStan-level%20max-brightgreen.svg)](phpstan.neon.dist)
[![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

Write [D2](https://d2lang.com) diagrams as text in your Twig templates and get inline SVG, rendered by Symfony.

> [!NOTE]
> Early development (0.6): the API may change between minor versions. See the [roadmap](#roadmap).

![How a diagram is rendered: a Twig template uses the |d2 filter, which sends a Diagram to the BinaryRenderer; the d2 binary reads it on stdin and writes the SVG on stdout.](docs/images/example.svg)

<sub>This diagram was rendered by the bundle itself from [`docs/example.d2`](docs/example.d2).</sub>

## Features

- Twig: `{{ source|d2 }}` filter, `{% d2 %}…{% endd2 %}` tag and `{{ d2_file('diagrams/architecture.d2') }}` function, all outputting inline SVG
- Markdown: ```` ```d2 ```` code blocks rendered by `|markdown_to_html` (league/commonmark)
- PNG and PDF output, and `|d2_data_uri` for HTML-to-PDF generators and emails
- Local `d2` binary, downloaded and verified by `bin/console d2:download`, or a [Kroki](https://kroki.io) server, or both with a fallback
- Cached rendering, static diagrams pre-rendered at `cache:warmup`
- Typed PHP API (`Renderer`, `Diagram`, `RenderOptions`, `Theme` and `Layout` enums), `d2:render` command and a Web Profiler panel

## Requirements

- PHP 8.2 or later
- Symfony 6.4, 7.4 or 8.x
- Twig 3.21 or later (`symfony/twig-bundle`), for the Twig filters, function and tag
- The [`d2` binary](https://d2lang.com/tour/install), downloaded for you by `bin/console d2:download` (Linux, macOS and Windows on amd64 or arm64), or a Kroki server

## Installation

```bash
composer require aymericcucherousset/d2-symfony
bin/console d2:download
```

With [Symfony Flex](https://symfony.com/doc/current/setup/flex.html), the bundle is registered automatically; otherwise add `Aymericcucherousset\D2Symfony\D2SymfonyBundle::class => ['all' => true]` to `config/bundles.php`. Add `/var/d2/` to your `.gitignore`, and run `d2:download` when you deploy too. No configuration is required.

## Usage

```twig
{{ 'shop -> payment: checkout'|d2 }}

{% d2 with { theme: 200, layout: 'elk' } %}
user -> app: {{ protocol }}
app -> db
{% endd2 %}

{{ d2_file('diagrams/architecture.d2', { sketch: true }) }}

<img src="{{ architecture|d2_data_uri }}" alt="Architecture"> {# PNG, e.g. for PDF generators #}
```

```php
use Aymericcucherousset\D2Symfony\Core\Diagram;
use Aymericcucherousset\D2Symfony\Core\Renderer;
use Aymericcucherousset\D2Symfony\Core\RenderOptions;
use Aymericcucherousset\D2Symfony\Core\Theme;

final class ArchitectureDiagram
{
    public function __construct(private Renderer $renderer) // autowired
    {
    }

    public function svg(): string
    {
        return $this->renderer->render(new Diagram('a -> b', new RenderOptions(theme: Theme::DarkMauve)));
    }
}
```

```bash
bin/console d2:render diagram.d2 -o public/diagram.svg --layout=elk
```

## Documentation

The full documentation is in [`docs/`](docs/index.rst):

- [Installation and first diagram](docs/index.rst)
- [Usage](docs/usage.rst): Twig, render options, PHP API, command line, Web Profiler, errors
- [Configuration reference](docs/configuration.rst)
- Guides: [caching and production](docs/caching.rst), [rendering with Kroki](docs/kroki.rst), [diagrams in Markdown](docs/markdown.rst), [PNG, PDF and emails](docs/pdf.rst)
- [Troubleshooting](docs/troubleshooting.rst)

## Backward compatibility

From 1.0, the bundle follows [Semantic Versioning](https://semver.org): minor and patch releases do not break the public API, which is:

- the `Core` namespace: `Renderer`, `VersionAwareRenderer` and the renderers, `Diagram`, `RenderOptions`, the `Theme`, `Layout` and `Format` enums and the exceptions;
- `D2SymfonyBundle` and its configuration, the `d2.renderer` service (autowired as `Renderer`) and the `cache.d2` pool;
- the Twig `|d2` and `|d2_data_uri` filters, the `d2_file()` function and the `{% d2 %}` tag;
- `D2CommonMarkExtension` (service `d2.commonmark.extension`);
- the `d2:download` and `d2:render` commands and their options.

Classes and methods marked `@internal`, and the other `d2.*` service IDs, are implementation details that may change in any release.

## Roadmap

| Milestone | Goal |
| --- | --- |
| [v0.1.0 — Working core](https://github.com/aymericcucherousset/d2-symfony/milestone/1) | Render a D2 diagram to SVG from Twig using a manually installed binary. |
| [v0.2.0 — Caching & Twig ergonomics](https://github.com/aymericcucherousset/d2-symfony/milestone/2) | Cached rendering, `{% d2 %}` tag, readable errors. |
| [v0.3.0 — Frictionless installation](https://github.com/aymericcucherousset/d2-symfony/milestone/3) | The d2 binary is downloaded automatically. |
| [v0.4.0 — Kroki renderer](https://github.com/aymericcucherousset/d2-symfony/milestone/4) | HTTP renderer for environments where binaries cannot run. |
| [v0.5.0 — Developer experience](https://github.com/aymericcucherousset/d2-symfony/milestone/5) | Profiler panel, rendering CLI, fully typed options. |
| [v0.6.0 — Formats & integrations](https://github.com/aymericcucherousset/d2-symfony/milestone/6) | PNG/PDF output, `.d2` files, Markdown code blocks. |
| [v1.0.0 — Stabilization](https://github.com/aymericcucherousset/d2-symfony/milestone/7) | Frozen API, complete documentation, release. |

## Development

```bash
composer install
composer ci        # PHP-CS-Fixer + PHPStan + Deptrac + PHPUnit
composer cs-fix    # apply coding standards
```

[Deptrac](deptrac.yaml) keeps `src/Core` isolated so it can become a standalone library: Core may only depend on `symfony/process`, `symfony/http-client-contracts`, `psr/cache` and `psr/log`, and never on the bundle code (`composer deptrac`).

Integration tests need the [`d2` binary](https://d2lang.com/tour/install) on your `PATH`; they are skipped otherwise (set `D2_REQUIRED=1` to make them fail instead).

CI runs PHPUnit against Symfony 6.4, 7.4 and 8.x on every PHP version each one supports (8.2 to 8.6) with the highest dependencies, plus a `--prefer-lowest` job for each Symfony version on its lowest PHP version. To test one Symfony version locally, restrict it with [Symfony Flex](https://github.com/symfony/flex):

```bash
composer global config allow-plugins.symfony/flex true && composer global require symfony/flex
SYMFONY_REQUIRE='7.4.*' composer update           # add --prefer-lowest for the lowest versions
```

To regenerate the README diagram after editing [`docs/example.d2`](docs/example.d2):

```bash
d2 --pad=20 docs/example.d2 docs/images/example.svg
```

## License

MIT — see [LICENSE](LICENSE).

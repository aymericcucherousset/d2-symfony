Caching and Production
======================

Rendering a diagram takes from a few milliseconds to a few seconds, so the
bundle renders each diagram only once and serves it from a cache afterwards.

The Cache
---------

Rendered diagrams are cached in the ``cache.d2`` pool, which is backed by
``cache.app``. The cache key covers the D2 source, the render options (format
included) and the version of the renderer, so:

* the same diagram is never rendered twice, even across templates;
* changing a diagram or its options renders it again, without clearing anything;
* with the local binary, diagrams are rendered again after a d2 upgrade: the
  version given by ``d2 --version`` is checked at most every 5 minutes;
* with Kroki, the key covers the URL of the server, not its version: clear the
  cache after upgrading a self-hosted Kroki server.

Clear the cache with:

.. code-block:: terminal

    $ php bin/console cache:pool:clear cache.d2

Cache keys include the paths of the fonts, but not the font files: clear
``cache.d2`` after replacing a font file in place.

.. _concurrent-requests:

Concurrent Requests
~~~~~~~~~~~~~~~~~~~

On a cold cache (after a deployment or a ``cache:pool:clear``), many requests
may need the same diagram at the same time. They do not each run d2: the first
one renders the diagram while the others wait for it, then read it from the
cache. The same goes for ``d2 --version``.

This relies on the ``get()`` method of `Symfony Cache Contracts`_, implemented
by every pool of the Symfony Cache component, ``cache.d2`` included. Note that:

* the lock is local to each server: with several servers sharing ``cache.d2``,
  each server renders a missing diagram at most once;
* Symfony Cache does not lock in the CLI SAPI (console commands, and servers
  running PHP in the CLI like RoadRunner or Swoole), nor on Windows;
* a PSR-6 pool that does not implement Cache Contracts, set with
  ``d2.cache.pool``, has no such protection: every request missing a diagram
  renders it.

Using Another Backend
~~~~~~~~~~~~~~~~~~~~~

``cache.d2`` is a regular cache pool, so it can be configured like any other
one, for instance to share rendered diagrams between servers:

.. code-block:: yaml

    # config/packages/cache.yaml
    framework:
        cache:
            pools:
                cache.d2:
                    adapter: cache.adapter.redis
                    provider: '%env(REDIS_URL)%'

You can also point ``d2.cache.pool`` to any PSR-6 pool service, or disable the
cache with ``d2.cache: false`` (every render then runs d2 again, which is only
useful to debug the renderer itself).

.. _prerendering:

Pre-rendering Static Diagrams
-----------------------------

When ``kernel.debug`` is false (production), ``{% d2 %}`` tags whose body and
options are constant are rendered once, when the template is compiled, and the
SVG is embedded in the compiled template. Since ``cache:warmup`` compiles every
template, static diagrams then never call d2 at runtime, even with an empty
cache.

A diagram is static when its body contains no Twig expression or tag and its
options are a literal hash:

.. code-block:: twig

    {# static: rendered when the template is compiled #}
    {% d2 with { theme: 200 } %}
    user -> app -> db
    {% endd2 %}

    {# dynamic: rendered (and cached) at runtime #}
    {% d2 %}
    user -> {{ app_name }}
    {% endd2 %}

Diagrams that cannot be rendered at compile time (syntax error, d2 missing on
the build machine…) are left untouched and rendered at runtime, where errors
point to the template line.

Pre-rendering is disabled in debug mode, as compiled templates outlive changes
to the ``d2`` configuration there. Force it either way with:

.. code-block:: yaml

    # config/packages/d2.yaml
    d2:
        twig:
            prerender_static: true # or false; null (default) = enabled when kernel.debug is false

The ``d2`` filter and the ``d2_file()`` function are always rendered at runtime,
and cached.

Deploying
---------

The downloaded binary lives in ``var/d2/``, which is not committed. Install it
when you deploy, before warming up the cache, so static diagrams are
pre-rendered:

.. code-block:: terminal

    $ composer install --no-dev --optimize-autoloader
    $ php bin/console d2:download
    $ php bin/console cache:warmup

The command does nothing when the configured version is already installed, so
it can run on every deployment. It needs network access to GitHub: on servers
without it, run it on the build machine and ship ``var/d2/`` with the
application, or install d2 with your system package manager and set
``d2.binary.path``.

Docker
~~~~~~

Install the binary in the image, so containers start without network access:

.. code-block:: dockerfile

    # Dockerfile
    COPY . /app
    WORKDIR /app
    RUN composer install --no-dev --optimize-autoloader \
        && php bin/console d2:download \
        && php bin/console cache:warmup

The binary is installed for the platform of the build: build the image for the
platform it runs on (e.g. ``--platform=linux/amd64``).

Platforms Without Binaries
~~~~~~~~~~~~~~~~~~~~~~~~~~

Some platforms (serverless, some PaaS and shared hosting) cannot run binaries.
Use Kroki there, or a ``chain`` that falls back to it: see :doc:`kroki`.
Rendered diagrams are cached the same way, so Kroki is only called once per
diagram.

Checklist
---------

* ``var/d2/`` is in ``.gitignore``, and ``d2:download`` runs on every deployment
  (or ``d2.binary.path`` points to an installed binary);
* ``cache:warmup`` runs after ``d2:download``;
* ``cache.d2`` uses a backend shared by your servers if you have several;
* ``d2.timeout`` suits your largest dynamic diagrams (10 seconds by default),
  and ``d2.console_timeout`` your largest static ones, pre-rendered by
  ``cache:warmup`` (60 seconds by default).

.. _`Symfony Cache Contracts`: https://symfony.com/doc/current/components/cache.html

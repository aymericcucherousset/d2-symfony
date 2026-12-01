Configuration Reference
=======================

No configuration is required. To change something, create a
``config/packages/d2.yaml`` file. This is the full reference, with the default
values:

.. code-block:: yaml

    # config/packages/d2.yaml
    d2:
        # How diagrams are rendered: "binary" (local d2), "kroki" (Kroki server
        # over HTTP) or "chain" (each renderer of "chain" in order).
        renderer: binary # One of "binary"; "kroki"; "chain"

        # Renderers tried in order when "renderer" is "chain"; the next one is used
        # only when the previous one is unavailable (missing binary, unreachable server).
        chain: [binary, kroki]

        # Kroki server used by the "kroki" renderer.
        kroki:
            # URL of the Kroki server: the public instance or a self-hosted one.
            base_url: 'https://kroki.io'
            # HTTP client service ID, e.g. a scoped client; a default client is
            # created when the service does not exist.
            http_client: http_client

        # Local d2 binary used by the "binary" renderer, and installed by d2:download.
        binary:
            # Name of the d2 executable looked up in the PATH, or path to it; null uses
            # the binary installed by d2:download, then "d2" from the PATH.
            path: null
            # Version of d2 installed by the d2:download command.
            version: v0.10.1
            # Directory where d2:download installs the binary.
            install_dir: '%kernel.project_dir%/var/d2'

        # Maximum rendering time in seconds during web requests; null disables the limit.
        timeout: 10.0
        # Maximum rendering time in seconds in the console (d2:render, cache:warmup,
        # workers); null disables the limit.
        console_timeout: 60.0

        # Render options applied to every diagram unless overridden; null means
        # "use the d2 default".
        defaults:
            theme: null         # d2 theme ID, e.g. 200 (Dark Mauve)
            dark_theme: null    # theme ID used when the browser is in dark mode
            layout: null        # One of "dagre"; "elk"; "tala"; null
            pad: null           # padding around the diagram, in pixels
            sketch: false       # hand-drawn look
            center: false       # center the SVG in its viewbox (local binary only)
            scale: null         # scale factor, e.g. 0.5; null fits SVG to the screen
            font_regular: null  # path to a .ttf file (local binary only)
            font_italic: null
            font_bold: null
            font_semibold: null
            untrusted: false    # sources come from users, see the security page

        # Cache rendered diagrams so each one is rendered only once.
        cache:
            enabled: true
            # PSR-6 cache pool service; "cache.d2" is created automatically with
            # FrameworkBundle.
            pool: cache.d2

        twig:
            # Render {% d2 %} tags with a constant body when templates are compiled
            # (cache:warmup); null enables it when kernel.debug is false.
            prerender_static: null
            # Directory that d2_file() paths are relative to; files outside of it
            # cannot be rendered.
            root_dir: '%kernel.project_dir%'

        markdown:
            # Treat d2 code blocks of Markdown documents as written by untrusted
            # users (e.g. comments), even when "defaults.untrusted" is false.
            untrusted: false

Run ``php bin/console config:dump-reference d2`` to print this reference for
your installed version, and ``php bin/console debug:config d2`` to see the
values of your application.

Invalid values (unknown theme ID or layout engine, negative padding, a scale of
``0``, unknown keys…) are rejected when the container is built.

``renderer``
------------

**type**: ``string`` **default**: ``binary``

The renderer used by the ``d2.renderer`` service, and therefore by Twig,
Markdown and the ``d2:render`` command:

``binary``
    Runs the local d2 binary (see the ``binary`` options). Fastest, works offline,
    and no data leaves the server.
``kroki``
    Sends the diagram to a Kroki server (see the ``kroki`` options and
    :doc:`kroki`).
``chain``
    Tries each renderer of the ``chain`` option, in order.

``chain``
---------

**type**: ``array`` **default**: ``[binary, kroki]``

The renderers tried in order when ``renderer`` is ``chain``. Each renderer may
only appear once. The next renderer is only tried when the current one is
unavailable; see :doc:`kroki`.

``kroki``
---------

``base_url``
~~~~~~~~~~~~

**type**: ``string`` **default**: ``https://kroki.io``

The URL of the Kroki server, which must be an absolute ``http`` or ``https``
URL. Diagrams are sent to it, so use a self-hosted instance for private
diagrams.

``http_client``
~~~~~~~~~~~~~~~

**type**: ``string`` **default**: ``http_client``

The ID of the HTTP client service used to call Kroki, for instance a
`scoped client`_ with authentication headers. When the service does not exist
(no FrameworkBundle HTTP client), a default client is created.

``binary``
----------

``path``
~~~~~~~~

**type**: ``string|null`` **default**: ``null``

The name of the d2 executable, looked up in the ``PATH``, or the path to it.
With ``null``, the binary installed by ``d2:download`` is used, then ``d2``
from the ``PATH``.

``version``
~~~~~~~~~~~

**type**: ``string`` **default**: ``v0.10.1``

The d2 version installed by ``d2:download``, like ``v0.10.1`` or ``0.10.1``. The
default is the version tested with the bundle; d2 v0.9.0 and v0.10.0 are supported
too.

``install_dir``
~~~~~~~~~~~~~~~

**type**: ``string`` **default**: ``%kernel.project_dir%/var/d2``

The directory where ``d2:download`` installs the binary, in a sub-directory per
version.

``timeout``
-----------

**type**: ``float|null`` **default**: ``10.0``

The maximum rendering time in seconds during web requests, for the binary and
for Kroki. ``null`` disables the limit (Kroki then uses the defaults of the HTTP
client).

When the binary takes longer, a ``RenderException`` is thrown. When Kroki takes
longer, the request fails like an unreachable server: a
``RemoteUnavailableException`` is thrown, and a ``chain`` moves on to its next
renderer.

Most diagrams render in well under a second, but large ones laid out with ELK
or TALA can take several seconds. A render runs while the request waits, and
holds a PHP worker: a long timeout lets a few slow diagrams (or, for diagrams
written by users, a few malicious ones) occupy every worker. Raise it for large
diagrams rather than disabling it, and keep it below ``max_execution_time``
and the timeout of your web server, so the error is the one of the bundle.

Diagrams are rendered once and then served from the cache (see
:doc:`caching`): the timeout matters on a cold cache, after a deployment, a
d2 upgrade or a change of the diagram. Requests waiting for the same diagram
(see :ref:`concurrent-requests`) wait for the render of the first one.

``console_timeout``
-------------------

**type**: ``float|null`` **default**: ``60.0``

The maximum rendering time in seconds in the console (the ``cli`` and
``phpdbg`` SAPIs): ``d2:render``, ``cache:warmup`` (which pre-renders static
``{% d2 %}`` tags, see :ref:`prerendering`) and Messenger workers. Nobody waits
for a page there, so a render may take longer. ``null`` disables the limit.

Application servers running PHP in the console, like RoadRunner or Swoole, also
use this timeout for web requests: set it to the value of ``timeout`` there.

``defaults``
------------

The render options applied to every diagram rendered by Twig, Markdown and
``d2:render``, unless overridden. ``null`` (or ``false`` for ``sketch``,
``center`` and ``untrusted``) means "use the d2 default". The options are
described in :ref:`render-options`; ``untrusted: true`` treats every source as
written by users (see :doc:`security`).

In PHP configuration files, ``theme``, ``dark_theme`` and ``layout`` also accept
the ``Theme`` and ``Layout`` enums:

.. code-block:: php

    // config/packages/d2.php
    use Aymericcucherousset\D2Symfony\Core\Layout;
    use Aymericcucherousset\D2Symfony\Core\Theme;
    use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

    return static function (ContainerConfigurator $container): void {
        $container->extension('d2', [
            'defaults' => [
                'theme' => Theme::NeutralDefault,
                'dark_theme' => Theme::DarkMauve,
                'layout' => Layout::Elk,
            ],
        ]);
    };

.. _themes:

Themes
~~~~~~

The ``Theme`` enum lists every official d2 theme (``d2 themes`` prints them
too):

====  ==========================  ====  ==========================
ID    ``Theme`` case              ID    ``Theme`` case
====  ==========================  ====  ==========================
0     ``NeutralDefault``          104   ``EvergladeGreen``
1     ``NeutralGrey``             105   ``ButteredToast``
3     ``FlagshipTerrastruct``     200   ``DarkMauve`` (dark)
4     ``CoolClassics``            201   ``DarkFlagshipTerrastruct``
                                        (dark)
5     ``MixedBerryBlue``          300   ``Terminal``
6     ``GrapeSoda``               301   ``TerminalGrayscale``
7     ``Aubergine``               302   ``Origami``
8     ``ColorblindClear``         303   ``C4``
100   ``VanillaNitroCola``
101   ``OrangeCreamsicle``
102   ``ShirleyTemple``
103   ``EarthTones``
====  ==========================  ====  ==========================

``Theme::isDark()`` tells whether a theme is a dark one.

``cache``
---------

``enabled``
~~~~~~~~~~~

**type**: ``boolean`` **default**: ``true``

Whether rendered diagrams are cached. ``cache: false`` is a shortcut to disable
it. See :doc:`caching`.

``pool``
~~~~~~~~

**type**: ``string`` **default**: ``cache.d2``

The PSR-6 cache pool service. With FrameworkBundle, the ``cache.d2`` pool is
created automatically, backed by ``cache.app``.

``twig``
--------

``prerender_static``
~~~~~~~~~~~~~~~~~~~~

**type**: ``boolean|null`` **default**: ``null``

Whether ``{% d2 %}`` tags with a constant body are rendered when templates are
compiled. ``null`` enables it when ``kernel.debug`` is false. See
:ref:`prerendering`.

``root_dir``
~~~~~~~~~~~~

**type**: ``string`` **default**: ``%kernel.project_dir%``

The directory that ``d2_file()`` paths are relative to. Files outside of it, and
files without the ``.d2`` extension, cannot be rendered.

``markdown``
------------

``untrusted``
~~~~~~~~~~~~~

**type**: ``boolean`` **default**: ``false``

Whether d2 code blocks of Markdown documents are untrusted: imports, icons,
links, classes and SQL constraints are rejected, and the rendered SVG is checked
(see :doc:`security`). Templates and ``.d2`` files stay trusted. Markdown blocks
are always untrusted when ``defaults.untrusted`` is ``true``.

Services
--------

=============================  =============================================
Service                        Description
=============================  =============================================
``d2.renderer``                the configured renderer, with the cache;
                               autowired as ``Renderer``
``d2.commonmark.extension``    the CommonMark extension, see :doc:`markdown`;
                               autowired as ``D2CommonMarkExtension``
``cache.d2``                   the cache pool of rendered diagrams
=============================  =============================================

The other ``d2.*`` services are implementation details and may change in any
release.

.. _`scoped client`: https://symfony.com/doc/current/http_client.html#scoping-client

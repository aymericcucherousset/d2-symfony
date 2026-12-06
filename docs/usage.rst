Usage
=====

Twig
----

The ``d2`` Filter
~~~~~~~~~~~~~~~~~

Pipe D2 source into the ``d2`` filter. It outputs the SVG markup, ready to be
inlined in your HTML:

.. code-block:: twig

    {{ 'shop -> payment: checkout'|d2 }}

Multi-line diagrams read best with a ``{% set %}`` block. Options override the
configured defaults:

.. code-block:: html+twig

    {% set architecture %}
    direction: right
    user -> app: HTTPS
    app -> db: SQL
    db: { shape: cylinder }
    {% endset %}

    <figure>
        {{ architecture|d2({ theme: 200, sketch: true }) }}
    </figure>

Twig variables work as usual: ``{{ diagram.source|d2 }}``.

.. _render-options:

Render Options
~~~~~~~~~~~~~~

The filter, the tag, the function and the ``d2:render`` command accept the same
options. They override the ``d2.defaults`` configuration (see
:doc:`configuration`), and ``null`` resets an option to the d2 default:

====================  =======================  =====================================================
Option                Value                    Effect
====================  =======================  =====================================================
``theme``             theme ID, e.g. ``200``   theme of the diagram (see :ref:`themes`)
``dark_theme``        theme ID                 theme used when the browser is in dark mode
``layout``            ``dagre``, ``elk``,      layout engine (``tala`` requires d2 v0.10.0, or the TALA plugin)
                      ``tala``
``pad``               integer                  padding around the diagram, in pixels (d2: ``100``)
``scale``             number                   scale factor, e.g. ``0.5``; ``null`` fits the screen
``sketch``            boolean                  hand-drawn look
``center``            boolean                  center the SVG in its viewbox (local binary only)
``font_regular``,     path to a ``.ttf`` file  fonts of the diagram (local binary only)
``font_italic``,
``font_bold``,
``font_semibold``
``format``            ``svg``, ``png``,        output format, only for ``d2_data_uri``
                      ``pdf``                  (see :doc:`pdf`)
``untrusted``         boolean                  the source comes from users: reject the d2 features
                                               that read server files or inject markup (see
                                               :doc:`security`)
``animate_interval``  milliseconds             play the steps, scenarios and layers of the diagram
                                               in turn, as one animated SVG (see :ref:`animations`)
====================  =======================  =====================================================

``d2``, ``{% d2 %}`` and ``d2_file()`` always output inline SVG: asking them for
another ``format`` throws an exception.

.. _animations:

Animated Diagrams
~~~~~~~~~~~~~~~~~

A diagram with `steps, scenarios or layers`_ has several boards. With
``animate_interval``, they are rendered as one SVG that shows each board in turn
for that many milliseconds, with CSS animations only (no script):

.. code-block:: twig

    {% d2 with { animate_interval: 1500 } %}
    shop -> payment
    steps: {
      1: { payment -> bank: authorize }
      2: { bank -> payment: OK }
    }
    {% endd2 %}

Animations require d2 v0.10.0 or later, the version installed by
``d2:download``; earlier versions cannot write them to stdout. They are only
rendered to SVG, so ``format: 'png'`` or ``'pdf'`` is rejected, and Kroki ignores
the option. Without ``animate_interval``, d2 refuses to render a diagram with
several boards to stdout.

.. _`steps, scenarios or layers`: https://d2lang.com/tour/composition

The ``d2`` Tag
~~~~~~~~~~~~~~

The ``{% d2 %}`` tag lets you write the diagram directly in the template, with
the same options:

.. code-block:: twig

    {% d2 with { layout: 'elk' } %}
    user -> app: {{ protocol }}
    {% for service in services %}
    app -> {{ service }}
    {% endfor %}
    {% endd2 %}

Twig variables and tags work inside the body. Their output is **not**
HTML-escaped, since it is D2 source: d2 escapes labels in the generated SVG.
A variable can therefore add any D2 to the diagram: when it holds user input,
use the ``untrusted`` option (see :doc:`security`).

When a D2 syntax error occurs, the error points to the template line of the
faulty D2 line, so the Symfony error page highlights it. Tags whose body is
constant can also be rendered when templates are compiled, see
:ref:`prerendering`.

The ``d2_file()`` Function
~~~~~~~~~~~~~~~~~~~~~~~~~~

Keep larger diagrams in ``.d2`` files, with syntax highlighting in your editor
and usable by the ``d2`` CLI, and render them with the ``d2_file()`` function,
which takes the same options:

.. code-block:: twig

    {{ d2_file('diagrams/architecture.d2') }}
    {{ d2_file('diagrams/' ~ name ~ '.d2', { theme: 200 }) }}

Paths are relative to the ``d2.twig.root_dir`` option (the project directory by
default). For safety, only files with the ``.d2`` extension inside that directory
can be rendered: absolute paths, ``../`` segments and symbolic links leading
outside of it are rejected. To restrict templates to a dedicated folder:

.. code-block:: yaml

    # config/packages/d2.yaml
    d2:
        twig:
            root_dir: '%kernel.project_dir%/diagrams' # then {{ d2_file('architecture.d2') }}

The file is read on every render and the cache key covers its content, so an
edited file is rendered again on the next request, without clearing any cache.
D2 errors name the file:

.. code-block:: text

    D2 syntax error at line 3, column 1: … (in D2 file "diagrams/architecture.d2")

PHP
---

Autowire the ``Renderer`` service anywhere in your application:

.. code-block:: php

    // src/Controller/DiagramController.php
    namespace App\Controller;

    use Aymericcucherousset\D2Symfony\Core\Diagram;
    use Aymericcucherousset\D2Symfony\Core\Layout;
    use Aymericcucherousset\D2Symfony\Core\Renderer;
    use Aymericcucherousset\D2Symfony\Core\RenderOptions;
    use Symfony\Component\HttpFoundation\Response;
    use Symfony\Component\Routing\Attribute\Route;

    final class DiagramController
    {
        public function __construct(private Renderer $renderer)
        {
        }

        #[Route('/diagram.svg')]
        public function __invoke(): Response
        {
            $svg = $this->renderer->render(new Diagram(
                'a -> b',
                new RenderOptions(layout: Layout::Elk, sketch: true),
            ));

            return new Response($svg, headers: ['Content-Type' => 'image/svg+xml']);
        }
    }

The service uses the configured renderer and cache. ``RenderOptions`` does not
apply ``d2.defaults``: the defaults are only applied by Twig, Markdown and the
``d2:render`` command.

``RenderOptions`` is immutable and validated on construction. Themes and layouts
are typed with the ``Theme`` and ``Layout`` enums; their IDs and names
(``theme: 200``, ``layout: 'elk'``) are accepted too:

.. code-block:: php

    use Aymericcucherousset\D2Symfony\Core\Layout;
    use Aymericcucherousset\D2Symfony\Core\RenderOptions;
    use Aymericcucherousset\D2Symfony\Core\Theme;

    $options = new RenderOptions(theme: Theme::NeutralDefault, darkTheme: Theme::DarkMauve, layout: Layout::Elk, scale: 0.75);
    $options = $options->withCenter()->withFonts(regular: '/path/to/Inter-Regular.ttf', bold: '/path/to/Inter-Bold.ttf');

    // the same names as in Twig and in the configuration
    $options = $options->merge(['sketch' => true, 'pad' => 20]);

Every ``with*()`` and ``merge()`` call returns a new instance.

Outside of the bundle, the renderers of the ``Core`` namespace can be created
directly:

.. code-block:: php

    use Aymericcucherousset\D2Symfony\Core\BinaryRenderer;
    use Aymericcucherousset\D2Symfony\Core\CachedRenderer;
    use Aymericcucherousset\D2Symfony\Core\Diagram;
    use Symfony\Component\Cache\Adapter\FilesystemAdapter;

    $renderer = new CachedRenderer(new BinaryRenderer(), new FilesystemAdapter('d2'));
    $svg = $renderer->render(new Diagram('a -> b'));

Command Line
------------

``d2:render``
~~~~~~~~~~~~~

The ``d2:render`` command (registered when ``symfony/console`` is installed)
renders a ``.d2`` file with the configured renderer and cache. The diagram goes to stdout unless ``--output`` (``-o``) is given:

.. code-block:: terminal

    $ php bin/console d2:render diagram.d2 > diagram.svg
    $ php bin/console d2:render diagram.d2 -o public/diagram.svg --theme=0 --dark-theme=200 --layout=elk --sketch
    $ cat diagram.d2 | php bin/console d2:render -

``--theme``, ``--dark-theme``, ``--layout``, ``--pad``, ``--scale``,
``--sketch``, ``--center`` and ``--animate-interval`` are available. Options that are not given use
``d2.defaults``, and ``--no-sketch`` / ``--no-center`` turn off a default.

``--format`` (``svg``, ``png`` or ``pdf``) selects the output format. Without
it, the extension of ``--output`` is used, and SVG otherwise:

.. code-block:: terminal

    $ php bin/console d2:render diagram.d2 -o docs/diagram.png
    $ php bin/console d2:render diagram.d2 --format=pdf > diagram.pdf

D2 syntax errors are reported as ``file:line:column: message``.

``d2:download``
~~~~~~~~~~~~~~~

The ``d2:download`` command installs the d2 binary, see :doc:`index`. It does
nothing when the configured version is already installed, unless ``--force``
(``-f``) is given.

Web Profiler
------------

With the Symfony profiler enabled (``symfony/web-profiler-bundle``) and
``kernel.debug`` on, a **D2** panel lists the diagrams rendered during the
request: a preview of each diagram, its collapsible D2 source and options, the
rendering time, cache hits and misses, and the renderer that produced it (with
the renderers skipped by a ``chain``). The toolbar shows the number of diagrams
and their total rendering time, in red when a render failed. Renders also
appear in the timeline of the Performance panel (``d2`` category).

Nothing is decorated in production or when the profiler is disabled.

Errors
------

Every exception thrown by the bundle implements
``Aymericcucherousset\D2Symfony\Core\Exception\D2Exception``:

================================  ==========================================================
Exception                         Thrown when
================================  ==========================================================
``RenderException``               d2 rejects the source or rendering fails (timeout, Kroki
                                  HTTP error…). ``getD2Line()`` and ``getD2Column()`` locate
                                  the first D2 error, ``getD2Errors()`` lists them all and
                                  ``getD2Error()`` returns the raw d2 output.
``BinaryNotFoundException``       the d2 binary is missing or not executable
``RemoteUnavailableException``    the Kroki server cannot be reached or returns a server
                                  error (HTTP 5xx)
``UnsupportedFormatException``    the renderer cannot produce the format (PNG or PDF with
                                  Kroki)
``NoRendererAvailableException``  in ``chain`` mode, every renderer is unavailable;
                                  ``getFailures()`` returns each error
``InvalidArgumentException``      a diagram or an option is invalid (empty source, unknown
                                  option…)
``UnsafeSourceException``         an untrusted source uses a feature that is not allowed
                                  (``getD2Line()`` gives its line), or the SVG rendered from
                                  it contains active content; see :doc:`security`
================================  ==========================================================

``BinaryNotFoundException``, ``RemoteUnavailableException``,
``UnsupportedFormatException`` and ``NoRendererAvailableException`` implement
``RendererUnavailableException``: catch it to handle "no renderer could run"
separately from D2 errors.

In templates, Twig wraps them in a ``Twig\Error\RuntimeError`` pointing to the
template line. For the ``{% d2 %}`` tag, a D2 syntax error points to the
template line of the faulty D2 line:

.. code-block:: text

    D2 syntax error at line 2, column 4: maps must be terminated with } in "page.html.twig" at line 14

The mapping is exact for static bodies; Twig expressions printing several lines
shift the lines after them. See :doc:`troubleshooting` for the most common
errors and their fixes.

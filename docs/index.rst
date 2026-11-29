D2 Symfony
==========

D2 Symfony renders `D2`_ diagrams in Symfony applications. Write diagrams as
text in Twig templates, ``.d2`` files or Markdown, and get inline SVG (or PNG
and PDF), rendered by the local ``d2`` binary or by a `Kroki`_ server, and
cached.

.. note::

    This documentation is written for the Symfony documentation builder. On
    GitHub, the table of contents and the links between pages are not rendered:
    browse the pages from the `documentation index of the README`_ instead.

.. image:: images/example.svg
    :alt: How a diagram is rendered: a Twig template uses the |d2 filter, which
          sends a Diagram to the BinaryRenderer; the d2 binary reads it on stdin
          and writes the SVG on stdout.

Requirements
------------

* PHP 8.2 or later;
* Symfony 6.4, 7.4 or 8.x;
* Twig 3.21 or later (``symfony/twig-bundle``), for the Twig filters, function
  and tag;
* the `d2 binary`_, which the bundle downloads for you (Linux, macOS and Windows
  on amd64 or arm64), or a Kroki server when binaries cannot run.

Some features need an optional package, which most Symfony applications
already have:

==============================  ==============================================
Package                         Needed for
==============================  ==============================================
``symfony/console``             the ``d2:download`` and ``d2:render`` commands
``symfony/http-client``         ``d2:download`` and the Kroki renderer
``ext-phar`` and ``ext-zlib``   ``d2:download`` (both are enabled by default)
``symfony/twig-bundle``         the Twig filters, function and tag
``league/commonmark``           Markdown code blocks (see :doc:`markdown`)
==============================  ==============================================

Without them, the bundle only registers what it can run: rendering with the
local binary from Twig needs ``symfony/twig-bundle`` and nothing else from this
list. A feature used without its package explains what to install.

Installation
------------

Step 1: Install the Bundle
~~~~~~~~~~~~~~~~~~~~~~~~~~

Open a command console, enter your project directory and execute:

.. code-block:: terminal

    $ composer require aymericcucherousset/d2-symfony symfony/http-client

``symfony/http-client`` is used by the next step, to download d2. Leave it out
if you install d2 yourself (see below) and do not use Kroki.

Applications that use `Symfony Flex`_ are done: the bundle is registered
automatically.

Applications that don't use Symfony Flex must register the bundle in the
``config/bundles.php`` file of the project:

.. code-block:: php

    // config/bundles.php
    return [
        // ...
        Aymericcucherousset\D2Symfony\D2SymfonyBundle::class => ['all' => true],
    ];

Step 2: Install the d2 Binary
~~~~~~~~~~~~~~~~~~~~~~~~~~~~~

Download d2 for your platform:

.. code-block:: terminal

    $ php bin/console d2:download

The command downloads d2 from the `d2 releases`_, verifies its
SHA-256 checksum and installs it in ``var/d2/<version>/``. Add ``/var/d2/`` to
your ``.gitignore`` file, and run the command when you deploy too (see
:doc:`caching`). Run it again with ``--force`` to reinstall the binary.

The version is pinned by the ``d2.binary.version`` option, to a version tested
with the bundle. To use your own installation instead, `install d2`_ in your
``PATH`` or set the ``d2.binary.path`` option. The bundle uses, in order,
``d2.binary.path``, the downloaded binary, then ``d2`` from the ``PATH``.

.. tip::

    When the hosting platform forbids running binaries (some PaaS, serverless
    or shared hosting), skip this step and render diagrams with Kroki instead:
    see :doc:`kroki`.

Your First Diagram
------------------

No configuration is required. Pipe D2 source into the ``d2`` filter to get the
SVG markup, ready to be inlined in your HTML:

.. code-block:: html+twig

    {# templates/checkout.html.twig #}
    <figure>
        {{ 'shop -> payment: checkout'|d2 }}
    </figure>

Read :doc:`usage` for the ``{% d2 %}`` tag, ``.d2`` files, render options, the
PHP API and the command line.

Learn More
----------

.. toctree::
    :maxdepth: 1

    usage
    configuration
    caching
    kroki
    markdown
    pdf
    security
    troubleshooting

.. _`D2`: https://d2lang.com
.. _`documentation index of the README`: https://github.com/aymericcucherousset/d2-symfony#documentation
.. _`Kroki`: https://kroki.io
.. _`d2 binary`: https://d2lang.com/tour/install
.. _`install d2`: https://d2lang.com/tour/install
.. _`Symfony Flex`: https://symfony.com/doc/current/setup/flex.html
.. _`d2 releases`: https://github.com/d2lang/d2/releases

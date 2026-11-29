PNG, PDF and Emails
===================

Diagrams render to SVG by default, which is what browsers display best. Some
places cannot use inline SVG: HTML-to-PDF generators, emails, documents sent
for download… The ``format`` option renders diagrams to PNG or PDF instead.

Requirements
------------

* **The local binary.** Kroki only renders D2 to SVG: with the ``kroki``
  renderer, PNG and PDF throw an ``UnsupportedFormatException``, and a ``chain``
  moves on to the next renderer (e.g. the local binary).
* **d2 v0.9.0 or later**, the version installed by ``d2:download``, renders PNG
  and PDF itself: there is nothing else to install.
* **Older d2 versions** render PNG and PDF with `Playwright`_: on the first
  export, d2 downloads Playwright and a headless Chromium into the cache
  directory of the user running PHP. That requires network access, a writable
  home directory, the system libraries Chromium depends on, and a
  ``d2.timeout`` (``d2.console_timeout`` in the console) long enough for the
  download. PNG output to stdout also
  requires d2 v0.6.9 or later. Installing d2 v0.9.0 with ``d2:download`` avoids
  all of this.

From PHP
--------

Set the ``format`` of the render options: the renderer then returns the binary
document.

.. code-block:: php

    use Aymericcucherousset\D2Symfony\Core\Diagram;
    use Aymericcucherousset\D2Symfony\Core\Format;
    use Aymericcucherousset\D2Symfony\Core\RenderOptions;
    use Symfony\Component\HttpFoundation\Response;

    $png = $renderer->render(new Diagram('a -> b', new RenderOptions(format: Format::Png, scale: 2.0)));

    return new Response($png, headers: ['Content-Type' => Format::Png->mimeType()]);

``Format::Svg``, ``Format::Png`` and ``Format::Pdf`` are accepted, as well as
their names (``format: 'pdf'``). A ``scale`` greater than 1 gives sharper PNG
images.

Rendered documents are cached like SVG, under a key that includes the format.
The Web Profiler previews PNG diagrams; PDF documents have no preview.

In Twig: Data URIs
------------------

The ``d2_data_uri`` filter returns a base64 ``data:`` URI, PNG by default. It is
meant for places where inline SVG does not work, such as HTML-to-PDF generators:

.. code-block:: html+twig

    <img src="{{ architecture|d2_data_uri }}" alt="Architecture">
    <img src="{{ architecture|d2_data_uri({ theme: 200, scale: 2 }) }}" alt="Architecture">
    {{ architecture|d2_data_uri({ format: 'svg' }) }} {# data:image/svg+xml;base64,… #}

The filter takes the same options as ``d2``, plus ``format`` (``svg``, ``png``
or ``pdf``).

HTML-to-PDF Generators
~~~~~~~~~~~~~~~~~~~~~~

Generators such as `Dompdf`_ or wkhtmltopdf often render inline SVG poorly or
not at all. Use PNG data URIs in the templates you convert to PDF:

.. code-block:: html+twig

    {# templates/invoice.pdf.twig #}
    <h1>Order workflow</h1>
    <img src="{{ workflow|d2_data_uri({ scale: 2 }) }}" alt="Order workflow" style="width: 100%">

Emails
------

``data:`` images work in some email clients, but others (Gmail in particular)
do not display them. For emails, render the PNG with the ``Renderer`` service
and attach it inline with `Symfony Mailer`_:

.. code-block:: php

    use Aymericcucherousset\D2Symfony\Core\Diagram;
    use Aymericcucherousset\D2Symfony\Core\Format;
    use Aymericcucherousset\D2Symfony\Core\RenderOptions;
    use Symfony\Component\Mime\Email;
    use Symfony\Component\Mime\Part\DataPart;

    $png = $renderer->render(new Diagram($source, new RenderOptions(format: Format::Png, scale: 2.0)));

    $email = (new Email())
        ->to('team@example.com')
        ->subject('Architecture')
        ->addPart((new DataPart($png, 'diagram.png', 'image/png'))->asInline())
        ->html('<img src="cid:diagram.png" alt="Architecture">');

Command Line
------------

``d2:render`` writes PNG and PDF documents too, see :doc:`usage`:

.. code-block:: terminal

    $ php bin/console d2:render diagram.d2 -o docs/diagram.png
    $ php bin/console d2:render diagram.d2 --format=pdf > diagram.pdf

It refuses to print a PNG or PDF document to an interactive terminal.

.. _`Playwright`: https://playwright.dev
.. _`Dompdf`: https://github.com/dompdf/dompdf
.. _`Symfony Mailer`: https://symfony.com/doc/current/mailer.html#embedding-images

Diagrams in Markdown
====================

With `league/commonmark`_ installed, ````d2`` fenced code blocks in Markdown
are rendered to inline SVG, so documentation pages and blog posts can hold
diagrams:

.. code-block:: markdown

    # Checkout

    ```d2
    shop -> payment: checkout
    payment -> bank: authorize
    ```

Other code blocks (````php``, blocks without a language, indented blocks…) are
rendered as usual, and so are empty ``d2`` blocks. The language is not case
sensitive, and words after it (````d2 title="Flow"``) are ignored.

With the ``markdown_to_html`` Twig Filter
-----------------------------------------

Install the Twig Markdown extension:

.. code-block:: terminal

    $ composer require league/commonmark twig/extra-bundle twig/markdown-extra

Then convert Markdown as usual:

.. code-block:: twig

    {{ article.body|markdown_to_html }}

There is nothing to configure: when ``league/commonmark`` is installed, the
bundle registers the ``d2.commonmark.extension`` service and tags it
``twig.markdown.league_extension``, so ``twig/extra-bundle`` adds it to its
CommonMark converter. Diagrams use the renderer, the cache and the
``d2.defaults`` options of the bundle.

With Your Own Converter
-----------------------

Add the extension to the environment of your converter. It can be autowired as
``Aymericcucherousset\D2Symfony\CommonMark\D2CommonMarkExtension``:

.. code-block:: php

    // src/Markdown/MarkdownConverter.php
    namespace App\Markdown;

    use Aymericcucherousset\D2Symfony\CommonMark\D2CommonMarkExtension;
    use League\CommonMark\GithubFlavoredMarkdownConverter;

    final class MarkdownConverter
    {
        private GithubFlavoredMarkdownConverter $converter;

        public function __construct(D2CommonMarkExtension $d2)
        {
            $this->converter = new GithubFlavoredMarkdownConverter();
            $this->converter->getEnvironment()->addExtension($d2);
        }

        public function toHtml(string $markdown): string
        {
            return $this->converter->convert($markdown)->getContent();
        }
    }

Without the bundle, create the extension from any renderer and options:

.. code-block:: php

    use Aymericcucherousset\D2Symfony\CommonMark\D2CommonMarkExtension;
    use Aymericcucherousset\D2Symfony\Core\BinaryRenderer;
    use Aymericcucherousset\D2Symfony\Core\RenderOptions;

    $extension = new D2CommonMarkExtension(new BinaryRenderer(), new RenderOptions(theme: 200));

Every diagram of the document uses the same options. They must render to SVG:
PNG and PDF options throw an ``InvalidArgumentException``.

Errors
------

A D2 error stops the conversion with a ``RenderException`` whose message gives
the line in the Markdown document:

.. code-block:: text

    D2 syntax error at line 2, column 6: maps must be terminated with } (at line 7 of the Markdown document)

When d2 does not give a line (a timeout, for instance), the message gives the
line of the code block instead. ``getD2Line()`` still returns the line in the D2
source.

.. caution::

    When the Markdown comes from untrusted users:

    * set the ``d2.markdown.untrusted`` option, or pass
      ``new RenderOptions(untrusted: true)`` to your own extension: d2 imports,
      icons and image shapes read files on the server, and some keywords inject
      markup in the page (see :doc:`security`);
    * set the ``html_input`` option of CommonMark to ``escape`` or ``strip``.
      It applies to the raw HTML written in the Markdown, not to the diagrams;
    * keep ``d2.timeout`` low, since anyone can then submit diagrams that take
      long to lay out.

    An unsafe diagram stops the conversion with an ``UnsafeSourceException``
    giving the line in the Markdown document.

.. _`league/commonmark`: https://commonmark.thephpleague.com

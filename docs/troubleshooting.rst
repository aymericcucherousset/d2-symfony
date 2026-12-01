Troubleshooting
===============

The d2 Binary Is Not Found
--------------------------

.. code-block:: text

    The d2 binary was not found or is not executable (tried "…/var/d2/v0.10.1/d2", "d2"). Run "bin/console d2:download" to install it, or set "d2.binary.path".

The bundle looks for d2 in this order: ``d2.binary.path``, the binary installed
by ``d2:download``, then ``d2`` from the ``PATH``.

* Run ``php bin/console d2:download``, also on the server (see :doc:`caching`):
  ``var/d2/`` is not committed.
* The message lists the paths that were tried. If you set ``d2.binary.path``,
  check that the file exists and is executable by the user running PHP
  (``chmod +x``), which may not be the user of your shell.
* ``d2`` from the ``PATH`` is the ``PATH`` of the PHP process: PHP-FPM and
  some web servers clear it. Set ``d2.binary.path`` to an absolute path instead.
* After changing ``d2.binary.version``, run ``d2:download`` again: each version
  is installed in its own directory.

If the platform cannot run binaries at all, use Kroki: see :doc:`kroki`.

``d2:download`` Fails
---------------------

``d2 does not publish binaries for this platform``
    d2 publishes binaries for Linux, macOS and Windows on amd64 and arm64 only.
    `Install d2`_ another way (package manager, build from source) and set
    ``d2.binary.path``.

``Unable to download "…"`` or ``Unable to download the d2 checksums``
    The server cannot reach GitHub. Check its network access and proxy, or run
    the command on a machine that can and copy ``var/d2/`` (for the same
    platform).

``Checksum mismatch for "…"``
    The downloaded archive does not match the checksum published by d2, and
    nothing was installed. Run the command again; if it keeps failing, a proxy
    may be altering the download.

``No checksum is published for "…"``
    The configured ``d2.binary.version`` does not exist, or does not support your
    platform. Check the `d2 releases`_.

``Unable to create the directory "…"``, ``Unable to write "…"``
    The user running the command cannot write to ``d2.binary.install_dir``
    (``var/d2/`` by default).

Syntax Errors
-------------

.. code-block:: text

    D2 syntax error at line 2, column 4: maps must be terminated with } in "page.html.twig" at line 14

The message gives the line and column in the D2 source. Where the diagram comes
from, the bundle adds where to look:

* ``{% d2 %}`` tags point to the template line of the faulty D2 line. The
  mapping is exact for static bodies: Twig expressions printing several lines
  shift the lines after them;
* ``d2_file()`` adds the file: ``(in D2 file "diagrams/architecture.d2")``;
* Markdown adds the line of the document: ``(at line 7 of the Markdown
  document)``;
* ``d2:render`` prints ``file:line:column: message``.

From PHP, ``RenderException::getD2Errors()`` lists every error, and
``getD2Error()`` returns the raw output of d2. To check a diagram on its own,
run ``php bin/console d2:render diagram.d2 > /dev/null``.

Since v0.10.1, ``annotation`` is a reserved keyword: quote a shape with that
name (``"annotation" -> b``). The underscore names (``sql_table``,
``stored_data``, ``theme-id`` in ``vars.d2-config``…) still work: d2 only warns
about them, which does not make a render fail, but prefer ``sql-table``,
``stored-data`` and ``theme``.

Rendering Times Out
-------------------

.. code-block:: text

    D2 rendering timed out after 10 seconds.

Large diagrams can take long to lay out. Increase ``d2.timeout`` (web requests,
10 seconds by default) or ``d2.console_timeout`` (console, 60 seconds by
default), split the diagram, or try another layout engine. With
Kroki, a timeout makes the server unavailable: a ``chain`` then moves on to its
next renderer.

Since v0.10.0, d2 lays out at most 1,024 objects and 1,024 connections per graph
with ``dagre`` and ``elk``: split larger diagrams into `boards`_, or arrange
unconnected shapes in a grid (``grid-columns``).

Kroki Errors
------------

``The Kroki request to "…" failed`` or ``Kroki returned HTTP 503``
    The server cannot be reached, timed out or failed. Check ``d2.kroki.base_url``
    and the network. With a ``chain``, the next renderer is used instead.

``D2 rendering failed: …`` or ``Kroki returned HTTP 401.``
    The server rejected the request (HTTP 4xx), with the response body in the
    message when there is one. A D2 syntax error is reported like with the
    binary; otherwise, check the authentication of a self-hosted instance
    (``d2.kroki.http_client``, see :doc:`kroki`).

``The Kroki renderer cannot render diagrams to PNG``
    Kroki only renders D2 to SVG: render PNG and PDF with the local binary, or
    with a ``[kroki, binary]`` chain.

``The D2 option "center" is not supported by Kroki and is ignored``
    This warning is logged on the ``d2`` channel: Kroki ignores ``center`` and
    the fonts.

A Diagram Is Not Updated
------------------------

Rendered diagrams are cached, but the cache key covers the source, the options
and the d2 version, so edits to the diagram, its options or its ``.d2`` file are
picked up right away. Some changes are not part of the key:

* **Font files** replaced in place (same path): clear the cache with
  ``php bin/console cache:pool:clear cache.d2``.
* **A self-hosted Kroki server** that was upgraded: clear ``cache.d2`` too.
* **Static ``{% d2 %}`` tags in production** are rendered into the compiled
  template (see :ref:`prerendering`): changes to the ``d2`` configuration
  apply after ``cache:clear``, like any configuration change.

Invalid Configuration or Options
--------------------------------

``The "d2.binary_path" option moved under "d2.binary"``
    Since 1.0, the options of the local binary are grouped:
    ``binary_path``, ``binary_version`` and ``install_dir`` are now
    ``binary.path``, ``binary.version`` and ``binary.install_dir`` (see
    :doc:`configuration`).

``Unknown D2 option(s) "…"; allowed options are "…"``
    An option given to ``d2``, ``{% d2 %}``, ``d2_file()`` or
    ``RenderOptions::merge()`` is misspelled. Option names use snake case:
    ``dark_theme``, ``font_regular``…

``Unknown d2 theme ID … for "theme"``
    Only official d2 themes are accepted; the message lists them (see
    :ref:`themes`).

``The "d2" filter and tag output inline SVG and cannot render to PNG``
    ``d2``, ``{% d2 %}`` and ``d2_file()`` only output SVG: use the
    ``d2_data_uri`` filter for PNG and PDF (see :doc:`pdf`).

``The D2 file "…" is outside of "…"`` or ``must have the ".d2" extension``
    ``d2_file()`` only renders ``.d2`` files inside ``d2.twig.root_dir``: use a
    path relative to that directory, without ``../``.

``Unsafe D2 source at line …: … not allowed in untrusted sources``
    The diagram is marked untrusted (the ``untrusted`` option, or
    ``d2.defaults.untrusted`` and ``d2.markdown.untrusted``) and uses a feature
    that reads files on the server or injects markup: imports, ``icon``,
    ``link``, ``class`` or ``constraint``. Remove it, or render the diagram as
    trusted if its author is. The check also matches these words in labels
    (``"link: here"``): reword them. See :doc:`security`.

``The SVG rendered from an untrusted D2 source contains …``
    d2 generated active content (a script, an event handler, a ``javascript:``
    URL…) from an untrusted source: the diagram is not output. Please report the
    source to the maintainers privately.

The ``tala`` Layout Fails
-------------------------

``tala`` is built into d2 v0.10.0 and later, the version installed by
``d2:download``. Older versions need the `TALA plugin`_ next to the d2 binary
used by the bundle: upgrade d2, or use ``dagre`` (the default) or ``elk``.

PNG or PDF Export Fails
-----------------------

With d2 versions older than v0.9.0, PNG and PDF are rendered with Playwright,
which d2 downloads with a headless Chromium on the first export. That fails
without network access, a writable home directory or the libraries Chromium
needs. Install d2 v0.9.0 or later with ``d2:download``: see :doc:`pdf`.

Images Are Missing in Emails
----------------------------

Some email clients, Gmail in particular, do not display ``data:`` images.
Attach the PNG inline instead: see :doc:`pdf`.

Getting Help
------------

Check the `issues`_ of the bundle, and open a new one with the full error
message and the versions of PHP, Symfony, the bundle and d2 (run the binary
with ``--version``, e.g. ``var/d2/v0.10.1/d2 --version``).

.. _`Install d2`: https://d2lang.com/tour/install
.. _`d2 releases`: https://github.com/d2lang/d2/releases
.. _`TALA plugin`: https://github.com/terrastruct/tala
.. _`boards`: https://d2lang.com/tour/composition/
.. _`issues`: https://github.com/aymericcucherousset/d2-symfony/issues

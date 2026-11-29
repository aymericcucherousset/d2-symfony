Rendering with Kroki
====================

`Kroki`_ is an HTTP service that renders diagrams, D2 included. Use it when the
hosting platform forbids running binaries (some PaaS, serverless or shared
hosting), or as a fallback when the local binary is missing.

Choosing a Renderer
-------------------

=======================  ====================================  ======================================
``renderer``             Renders with                          Use it when
=======================  ====================================  ======================================
``binary`` (default)     the local ``d2`` binary               you can run binaries: fastest, works
                                                               offline, no data leaves the server
``kroki``                a Kroki server, over HTTP             the platform forbids running binaries
``chain``                each renderer of ``chain``, in order  you want a fallback, e.g. the binary in
                                                               production and Kroki on machines where
                                                               d2 is not installed
=======================  ====================================  ======================================

.. caution::

    With ``kroki`` or ``chain``, the D2 source of your diagrams may be sent to
    the Kroki server. The default one is the public ``https://kroki.io``
    instance: use a self-hosted instance for private diagrams.

Using Kroki
-----------

.. code-block:: yaml

    # config/packages/d2.yaml
    d2:
        renderer: kroki
        kroki:
            base_url: https://kroki.example.com # optional, defaults to https://kroki.io

Kroki needs ``symfony/http-client``: the container fails to build without it.

.. code-block:: terminal

    $ composer require symfony/http-client

Kroki is called through the ``http_client`` service of FrameworkBundle, so the
`HTTP client`_ configuration (proxy, retries…) applies. Without it, a default
client is created. Rendered diagrams are cached like any other (see
:doc:`caching`), so Kroki is only called once per diagram.

Supported Options
~~~~~~~~~~~~~~~~~

Kroki receives the ``theme``, ``dark_theme``, ``layout``, ``pad``, ``sketch`` and
``scale`` options. It ignores ``center`` and the fonts: a warning is logged on
the ``d2`` channel when a diagram uses them.

Kroki only renders D2 to SVG: PNG and PDF (see :doc:`pdf`) throw an
``UnsupportedFormatException``.

Self-hosted Instances
~~~~~~~~~~~~~~~~~~~~~

Kroki can be run with Docker (``docker run -p 8000:8000 yuzutech/kroki``, see
the `Kroki installation guide`_). To authenticate against an instance, create a
`scoped client`_ with the right headers and give its ID to
``d2.kroki.http_client``:

.. code-block:: yaml

    # config/packages/framework.yaml
    framework:
        http_client:
            scoped_clients:
                kroki.client:
                    base_uri: 'https://kroki.example.com'
                    headers:
                        Authorization: 'Bearer %env(KROKI_TOKEN)%'

    # config/packages/d2.yaml
    d2:
        renderer: kroki
        kroki:
            base_url: https://kroki.example.com
            http_client: kroki.client

Falling Back with a Chain
-------------------------

The ``chain`` renderer tries each renderer of ``d2.chain`` in order:

.. code-block:: yaml

    # config/packages/d2.yaml
    d2:
        renderer: chain
        chain: [binary, kroki] # default order

The next renderer is only tried when the current one is **unavailable**:

* the d2 binary is missing or not executable;
* the Kroki server cannot be reached, times out or returns a server error
  (HTTP 5xx);
* the renderer cannot produce the format, e.g. Kroki and PNG: a ``[kroki,
  binary]`` chain renders SVG with Kroki and PNG with the binary.

D2 syntax errors and binary timeouts are thrown right away, since another
renderer would not do better. When every renderer is unavailable, a
``NoRendererAvailableException`` lists each error.

The Web Profiler shows which renderer produced each diagram, and the renderers
that were skipped.

Without the Bundle
------------------

The renderers of the ``Core`` namespace can be created directly:

.. code-block:: php

    use Aymericcucherousset\D2Symfony\Core\BinaryRenderer;
    use Aymericcucherousset\D2Symfony\Core\ChainRenderer;
    use Aymericcucherousset\D2Symfony\Core\KrokiRenderer;
    use Symfony\Component\HttpClient\HttpClient;

    $renderer = new ChainRenderer([
        new BinaryRenderer(),
        new KrokiRenderer(HttpClient::create(), 'https://kroki.io', timeout: 10.0, logger: $logger),
    ]);

.. _`Kroki`: https://kroki.io
.. _`HTTP client`: https://symfony.com/doc/current/http_client.html
.. _`Kroki installation guide`: https://docs.kroki.io/kroki/setup/install/
.. _`scoped client`: https://symfony.com/doc/current/http_client.html#scoping-client

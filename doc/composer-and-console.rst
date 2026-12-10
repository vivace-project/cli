Composer and the Console
========================

Composer
--------

``vivace composer`` runs Composer with the arguments as they are, without the
memory limit of PHP:

.. code-block:: terminal

    $ vivace composer update
    $ vivace composer require symfony/mailer
    $ vivace composer --version

It takes the Composer in your ``PATH``. Without one, it downloads the latest
stable ``composer.phar`` once into its cache directory and checks it against
the SHA-256 that getcomposer.org publishes.

In the :doc:`development mode </development-mode>`, a command that changes
``vendor/`` (``install``, ``update``, ``require``, ``remove``, ``reinstall``)
links the same packages again afterwards, so the development mode stays. A
change to ``composer.json``, such as a new requirement, goes into the copy of
the development mode as well.

The Console
-----------

``vivace console`` runs ``bin/console`` of the Symfony application the current
directory belongs to, also from a subdirectory, with the arguments as they
are:

.. code-block:: terminal

    $ vivace console cache:clear
    $ vivace console debug:router --help

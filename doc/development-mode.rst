Trying a Fix: the Development Mode
==================================

The development mode switches Vivace packages of an application from their
releases to your checkouts, so you can try a fix in your application before
it is released. One command switches, one switches back, and the files of the
project that git tracks stay as they are.

The Workspace
-------------

The workspace is the directory with your checkouts of the Vivace repositories,
side by side as the GitHub organization has them: a core package in
``core/packages/<name>`` (the monorepo), every other package in ``<name>``:

.. code-block:: text

    ~/Projects/vivace/core/packages/admin-bundle/
    ~/Projects/vivace/core/packages/admin-orm-bundle/
    ~/Projects/vivace/adminlte-theme-bundle/
    ~/Projects/vivace/audit-bundle/

Name it once with ``--workspace``; the CLI remembers it. The environment
variable ``VIVACE_WORKSPACE`` overrides it.

Linking Packages
----------------

.. code-block:: terminal

    $ vivace dev:link audit-bundle --workspace=~/Projects/vivace
    $ vivace dev:link audit-bundle admin-bundle
    $ vivace dev:link

A package is named with or without ``vivace-project/``. Without a package,
``dev:link`` links every Vivace package of the project that the workspace has
a checkout of. Only Vivace packages the project already has can be linked.

Only the linked packages are updated; the others stay as ``composer.lock`` has
them. When the checkout needs a newer dependency, let Composer update it with
``--with-dependencies`` (``-w``) or ``--with-all-dependencies`` (``-W``);
``--composer-option`` passes any other option to ``composer update``, for
example ``--composer-option=--ignore-platform-reqs``.

``dev:status`` shows where each Vivace package of the project comes from, with
the branch of a checkout:

.. code-block:: terminal

    $ vivace dev:status

What Changes in the Project
---------------------------

``composer.json``, ``composer.lock`` and ``symfony.lock`` stay untouched. The
development mode works on copies of them, ``composer.local.json``,
``composer.local.lock`` and ``symfony.local.lock``, which the CLI adds to
``.git/info/exclude``, so they stay out of ``git status``:

* ``composer.local.json`` has one path repository per linked package in front
  of Packagist, and Composer symlinks the checkout into ``vendor/``: a change in
  the checkout is live at once;
* a checkout is linked as the branch alias of its main branch (``1.x-dev``),
  whatever branch it is on, so the constraints of the project and of the other
  packages (``^1.0``) still accept it;
* in a Symfony application, the public files of the bundles are installed again
  as relative symlinks (``assets:install --symlink --relative``), so a new build
  in a checkout, such as ``npm run build`` in the theme, reaches the
  application.

Switching Back
--------------

.. code-block:: terminal

    $ vivace dev:unlink audit-bundle
    $ vivace dev:unlink

With packages, ``dev:unlink`` switches those back to their releases and keeps
the others linked. Without packages, or when none would stay linked, it ends
the development mode: it removes the copies and runs ``composer install``,
which replaces the symlinks in ``vendor/`` with the releases of
``composer.lock``. Your checkouts stay as they are.

Restarting the Server
---------------------

After a switch, restart the PHP server of the application. A running PHP
process keeps the paths it resolved in its realpath cache; it would load a
class from the old and from the new place and fail with "Cannot redeclare
class". A server of the Symfony CLI is restarted for you.

If Composer or PHP run in a container, the workspace must be mounted there at
the same path relative to the application, otherwise the symlinks lead nowhere.

Composer in the Development Mode
--------------------------------

A plain ``composer update`` installs the released packages again and leaves
the development mode behind, while its copies stay. ``vivace composer``
links the same packages again after a command that changes ``vendor/``, see
:doc:`Composer and the Console </composer-and-console>`.

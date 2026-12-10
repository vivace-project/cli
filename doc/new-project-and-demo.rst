A New Project, the Demo and the Documentation
=============================================

A New Project
-------------

``new`` creates a Symfony project with the Vivace admin:

.. code-block:: terminal

    $ vivace new my-admin

It creates the project from ``symfony/skeleton`` and sets up the admin as its
installation guide describes it:

* ``vivace-project/admin-bundle`` with the bundles it needs in
  ``config/bundles.php``;
* ``vivace-project/admin-orm-bundle`` and the Doctrine ORM;
* ``vivace-project/adminlte-theme-bundle``, the AdminLTE 4 theme;
* ``config/packages/vivace_admin.yaml`` with the role security handler and
  ``config/routes/vivace_admin.yaml`` with the routes below ``/admin``;
* a firewall with a login page at ``/admin/login`` and one user with the role
  ``ROLE_SUPER_ADMIN``; its password hash goes into ``.env.local``, which is not
  committed, and the password is printed once;
* a SQLite database in ``var/``.

It ends with ``assets:install`` and checks the container and the routes. Start
the server with ``symfony serve`` or ``php -S 127.0.0.1:8000 -t public``, log
in at ``/admin/login`` and `create your first admin`_.

The options:

``--title``
    The title of the admin, by default derived from the name of the directory.

``--user``
    The name of the admin user, ``admin`` by default.

``--no-theme``
    Without the AdminLTE theme, with the admin's own layout. Below PHP 8.4,
    which the theme requires, this is needed.

``--no-orm``
    Without the Doctrine ORM and its admin integration, for a storage of your
    own.

``--symfony``
    The version of Symfony, for example ``7.4.*``; by default the newest one
    your PHP can run.

``--no-sqlite``
    Keeps the database of the Doctrine recipe in ``.env`` instead of a SQLite
    file.

The Demo
--------

``demo`` clones `the demo application`_, installs its packages, loads its data,
the records of a fictive supplier for the building trade, and starts it: with
the Symfony CLI if it is installed, otherwise with PHP's built-in web server.

.. code-block:: terminal

    $ vivace demo
    $ vivace demo --serve-only

Log in as ``anna`` (or ``marco``, ``sophie``, ``petra``, ``lukas``) with the
password ``demo``. The demo lands in ``vivace-demo/`` unless you name another
directory; ``--no-serve`` sets it up without starting it, ``--serve-only``
starts a demo set up before, and ``--port`` chooses the port of the web server
(``8000`` by default). The demo needs PHP 8.4 and git.

The Documentation
-----------------

``docs`` opens this documentation site in your browser, in the version that
the project of the current directory has installed: "latest" for a development
version, the newest release outside a project.

.. code-block:: terminal

    $ vivace docs admin-bundle
    $ vivace docs adminlte-theme-bundle --print

Without a package, it opens the start page; ``--print`` only prints the
address.

.. _`create your first admin`: https://docs.vivace-project.org/admin-bundle/stable/getting_started/creating_an_admin.html
.. _`the demo application`: https://github.com/vivace-project/demo

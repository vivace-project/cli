Checking and Updating a Project
===============================

Checking a Project
------------------

``doctor`` checks the project the current directory belongs to:

.. code-block:: terminal

    $ vivace doctor

* PHP and the extensions the installed Vivace packages require;
* the six core packages in lockstep, with one version for all of them;
* the Vivace packages accept each other's versions, the theme those of the
  core among them;
* the public files of the bundles are installed (``public/bundles/``), and
  those of a linked package follow its checkout;
* a :doc:`development mode </development-mode>` that does not match
  ``vendor/``, for example after a plain ``composer install``;
* Sonata packages in ``composer.lock`` that cannot run next to Vivace;
* published vulnerabilities of the installed packages (``composer audit``,
  which needs the network; ``--no-audit`` skips it).

The exit code is ``0`` when no check failed, warnings included, and ``1``
otherwise, so ``doctor`` also works in a CI job.

Updating the Vivace Packages
----------------------------

``update`` requires the Vivace packages of ``composer.json`` anew at their
newest releases, with ``composer require ... --with-all-dependencies``:

.. code-block:: terminal

    $ vivace update --dry-run
    $ vivace update

* the six core packages together at the newest core release, as they are
  released in lockstep;
* every other Vivace package at its own newest release.

The constraints become ``^<major>.<minor>`` of that release, so a new major
version is taken as well: read its upgrade notes first. Composer refuses a
release that does not fit the PHP or the Symfony of the project and says why.

``update`` does not run in the development mode: switch back with
``vivace dev:unlink`` first.

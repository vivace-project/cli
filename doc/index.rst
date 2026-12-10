Vivace CLI
==========

The Vivace CLI is the command ``vivace`` for applications that use Vivace. It
switches the Vivace packages of an application between their releases and your
checkouts, to try a fix before it is released; it runs Composer and the console
of a project, checks a project and brings its Vivace packages to their newest
releases, migrates an application from Sonata, creates a new project with the
admin and sets up the demo.

The CLI is part of `Vivace`_, but it is not one of the core packages: it has
its own repository and releases.

Table of Contents
-----------------

* :doc:`Trying a Fix: the Development Mode </development-mode>` (linking
  checkouts, the workspace, what changes in the project, switching back,
  restarting the server)
* :doc:`Composer and the Console </composer-and-console>` (Composer without the
  memory limit, the console of the project)
* :doc:`Checking and Updating a Project </checking-and-updating>` (the checks
  of ``doctor``, the newest releases with ``update``)
* :doc:`Migrating from Sonata </migrating>` (the bundled migrator)
* :doc:`A New Project, the Demo and the Documentation </new-project-and-demo>`
  (``new``, ``demo``, ``docs``)

Technical Requirements
----------------------

The CLI requires PHP 8.2 or higher with the extension ``openssl`` (and
``phar`` for the PHAR), and git. A new project with the AdminLTE theme and the
demo need PHP 8.4, as the theme and the demo do.

Installation
------------

As a PHAR
~~~~~~~~~

Download ``vivace.phar`` and its checksum from the `latest release`_, check
the checksum and put the PHAR into your ``PATH``:

.. code-block:: terminal

    $ curl -LO https://github.com/vivace-project/cli/releases/latest/download/vivace.phar
    $ curl -LO https://github.com/vivace-project/cli/releases/latest/download/vivace.phar.sha256
    $ sha256sum --check vivace.phar.sha256
    $ chmod +x vivace.phar
    $ sudo mv vivace.phar /usr/local/bin/vivace

On macOS, ``shasum -a 256 --check vivace.phar.sha256`` checks the checksum.

The checksum tells a broken download, not a forged release, as both come from
the same release. The release workflow also attests where the PHAR was built;
with the `GitHub CLI`_, verify that attestation:

.. code-block:: terminal

    $ gh attestation verify vivace.phar --repo vivace-project/cli

With Composer
~~~~~~~~~~~~~

.. code-block:: terminal

    $ composer global require vivace-project/cli

The global ``vendor/bin`` directory of Composer must be in your ``PATH``;
``composer global config bin-dir --absolute`` shows it.

Updating
~~~~~~~~

``self-update`` replaces the PHAR with the newest release, checked against the
SHA-256 published with it; ``--verify-attestation`` also verifies the
attestation with the GitHub CLI, and ``--check`` only tells whether a newer
release exists:

.. code-block:: terminal

    $ vivace self-update

Installed with Composer, the CLI is updated by Composer:

.. code-block:: terminal

    $ composer global update vivace-project/cli

Usage
-----

``vivace list`` shows every command, ``vivace help <command>`` explains one.
Run the commands in the directory of your application or in one of its
subdirectories:

.. code-block:: terminal

    $ vivace dev:link audit-bundle --workspace=~/Projects/vivace
    $ vivace composer update
    $ vivace doctor
    $ vivace new my-admin

Shell Completion
~~~~~~~~~~~~~~~~

The CLI completes commands, options and package names in Bash, Zsh and Fish.
``vivace completion --help`` explains how to set it up for your shell.

.. _`Vivace`: https://vivace-project.org/
.. _`latest release`: https://github.com/vivace-project/cli/releases/latest
.. _`GitHub CLI`: https://cli.github.com/

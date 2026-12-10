Migrating from Sonata
=====================

The CLI comes with the `Vivace Migrator`_, which moves a Symfony application
from the Sonata packages that Vivace continues to Vivace. With the CLI, the
application needs no development dependency for the move:

.. code-block:: terminal

    $ vivace migrate --dry-run
    $ vivace migrate --report=migration.md

``migrate`` works like the command of the migrator package and takes the same
options:

* ``--dry-run`` prints the report and writes nothing;
* ``--report`` also saves the report as Markdown;
* ``--target`` names the root directory of the application, the current
  directory by default;
* ``--force`` applies the rules also to a project whose ``composer.json``
  requires neither the Sonata packages that Vivace continues nor their Vivace
  successors. Without it, such a project, a library or a tool for example, is
  left alone: its own code may name Sonata on purpose.

The working tree must have no uncommitted changes, so that ``git diff`` shows
the result; ``migrate`` never commits, and a second run changes nothing.

The documentation of the migrator describes what to do before, what the
migration changes, how to read its report and what is left to do by hand:
`Vivace Migrator`_.

.. _`Vivace Migrator`: https://docs.vivace-project.org/migrator/

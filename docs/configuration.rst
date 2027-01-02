Configuration
=============

To do anything useful, once installed, you should configure Behat Code Coverage according to your project needs.

Each of the settings described below has a direct equivalent in PHPUnit, if your codebase uses both testing frameworks
you may wish to ensure the settings are aligned between the two tools.

Settings are configured in your project's ``behat.php`` or ``behat.dist.php``.

Driver
------
In order to generate code coverage data, you must have a code coverage driver installed - you may use either Xdebug or
the PCOV extension. Drivers are detected at runtime, they do not need to be configured.

PCOV collects line coverage and needs no extra Behat command-line flag.

Xdebug needs Behat's ``--xdebug`` flag. Every Behat version this library supports (3.27 and later 3.x releases, and
4.x) restarts PHP with Xdebug unloaded unless that flag is present, or an Xdebug debugging session is already active.
When Xdebug is the only driver installed and Behat is started without ``--xdebug``, this extension prints a warning
that no coverage driver is available and continues without writing a report.

.. code::

    vendor/bin/behat --xdebug

Xdebug 3 also needs coverage mode enabled, for example with the ``XDEBUG_MODE=coverage`` environment variable or the
``xdebug.mode=coverage`` PHP setting. ``--xdebug`` keeps Xdebug loaded; coverage mode is what allows php-code-coverage
to collect data. If Xdebug is loaded without coverage mode, this extension prints a warning and continues without a
report.

When both PCOV and Xdebug are installed, php-code-coverage uses PCOV for line coverage. Omitting ``--xdebug`` still
produces a line coverage report in that setup, because PCOV remains available after Behat unloads Xdebug. Branch and
path coverage still require Xdebug, so pass ``--xdebug`` when you want those metrics.

Filter
------
A filter is the mechanism to include (or exclude) directories or files from the generated coverage reports. Technically
this is an optional configuration setting, but practically speaking most projects will want to configure this to report
only on their own source files rather than e.g. test files or vendor files.

For directories, list them by **key**. Optionally, you can specify a prefix or suffix:

.. code:: php

    use Behat\Config\Config;
    use Behat\Config\Extension;
    use Behat\Config\Profile;
    use Behat\Config\Suite;
    use DVDoug\Behat\CodeCoverage\Extension as CodeCoverageExtension;

    return (new Config())
        ->withProfile((new Profile('default'))
            ->withExtension(new Extension(CodeCoverageExtension::class, [
                'filter' => [
                    'include' => [
                        'directories' => [
                            'src' => [
                                'suffix' => 'Controller.php',
                            ],
                            'src/Repository' => [
                                'prefix' => 'API',
                            ],
                        ],
                    ],
                    'exclude' => [
                        'directories' => [
                            'tests/data' => null, // null config means no prefix or suffix i.e. all files
                        ],
                    ],
                ],
            ]));

For files, list them by **name**:

.. code:: php

    use Behat\Config\Config;
    use Behat\Config\Extension;
    use Behat\Config\Profile;
    use Behat\Config\Suite;
    use DVDoug\Behat\CodeCoverage\Extension as CodeCoverageExtension;

    return (new Config())
        ->withProfile((new Profile('default'))
            ->withExtension(new Extension(CodeCoverageExtension::class, [
                'filter' => [
                    'include' => [
                        'files' => [
                            'bootstrap.php',
                            'index.php',
                        ],
                    ],
                    'exclude' => [
                        'files' => [
                            'src/ExcludeMe.php',
                            'src/ExcludeMeToo.php',
                        ],
                    ],
                ],
            ])));

Filters have an additional setting that controls whether files that have not been covered are included in the report.
By default uncovered files are **included**.

.. code:: php

    use Behat\Config\Config;
    use Behat\Config\Extension;
    use Behat\Config\Profile;
    use Behat\Config\Suite;
    use DVDoug\Behat\CodeCoverage\Extension as CodeCoverageExtension;

    return (new Config())
        ->withProfile((new Profile('default'))
            ->withExtension(new Extension(CodeCoverageExtension::class, [
                'filter' => [
                    'includeUncoveredFiles' => true // defaults to true
                ]
            ])));

* *Included* means that the file is incorporated into the reporting, showing up as 0% covered. This allows you to see
  files that you haven't written any tests for yet. If you choose not to include uncovered files, then only files that
  have been loaded by your test suite (whether directly or indirectly) will be shown on the report.

* Uncovered files, by definition, will not been loaded into the PHP runtime environment during the execution of the test
  suite. This means that they have not been analysed by the coverage driver for detection of things like executable vs
  non-executable lines, dead code detection or calculation of branches and paths.

Reports
-------
Behat Code Coverage allows you to generate reports in any/all of the report formats provided by ``php-code-coverage``.
Reports are configured under the ``reports`` key. The JSONL format is available from php-code-coverage 14.4.

Text
^^^^
The text report is the easiest way to get started. By default it prints the report results to the screen after each test
run. It is configured by setting the ``text`` key. The default values are outlined below:

.. code:: php

    use Behat\Config\Config;
    use Behat\Config\Extension;
    use Behat\Config\Profile;
    use Behat\Config\Suite;
    use DVDoug\Behat\CodeCoverage\Extension as CodeCoverageExtension;

    return (new Config())
        ->withProfile((new Profile('default'))
            ->withExtension(new Extension(CodeCoverageExtension::class, [
                'reports' => [
                    'text' => [
                        'showColors' => false,
                        'showOnlySummary' => false,
                        'showUncoveredFiles' => false,
                        'lowUpperBound' => 50,
                        'highLowerBound' => 90,
                        'target' => null,  // defaults to null, i.e. only output to screen
                    ],
                ],
            ])));

* ``target`` defaults to ``null``, which prints the report to the screen. When a file path is given, the report is
  written to that file. The report is still printed to the screen as well.
* If ``showColors`` is ``true``, the results will be output in a colour-coded format, red for low coverage, amber/yellow
  for a medium amount of coverage and green for high coverage. If desired, the thresholds for each colour can be
  configured via ``lowUpperBound`` and ``highLowerBound``.
* If you have a large codebase, outputting the coverage data for each and every individual file to the CLI may be too
  be noisy to be helpful. If so, you can set ``showOnlySummary`` to ``true`` which will output only a project-level
  overview.
* By default, when showing data for individual files the text report does not show data for uncovered files
  (even if data collection enabled under ``filter``). This can be changed if desired by setting ``showUncoveredFiles``
  to true. Note that this is a report-specific display option only, choosing not to show uncovered files in the text
  report has no impact on whether they are included in other types of report.

HTML
^^^^
The HTML report is the most common format of report. As well as a summary report for the project providing high-level
data, it also includes a detailed overview of each file showing the coverage on a function by function, line by line
basis. It is configured by setting the ``html`` key. The default values are outlined below:

.. code:: php

    use Behat\Config\Config;
    use Behat\Config\Extension;
    use Behat\Config\Profile;
    use Behat\Config\Suite;
    use DVDoug\Behat\CodeCoverage\Extension as CodeCoverageExtension;

    return (new Config())
        ->withProfile((new Profile('default'))
            ->withExtension(new Extension(CodeCoverageExtension::class, [
                'reports' => [
                    'html' => [
                        'target' => '<directory>',  // no default value, you must specify
                        'lowUpperBound' => 50,
                        'highLowerBound' => 90,
                        'colors' => [
                            'successLow' => '#d6e6f2',
                            'successLowDark' => '#1e3550',
                            'successMedium' => '#b3d1e8',
                            'successMediumDark' => '#2d4f6e',
                            'successHigh' => '#8cb4d5',
                            'successHighDark' => '#2a4a6b',
                            'successBar' => '#1a73b4',
                            'successBarDark' => '#1560a0',
                            'warning' => '#fdf0d5',
                            'warningDark' => '#3d3010',
                            'warningBar' => '#e5a100',
                            'warningBarDark' => '#b88a00',
                            'danger' => '#fad4c0',
                            'dangerDark' => '#4a2a10',
                            'dangerBar' => '#d45500',
                            'dangerBarDark' => '#b54400',
                            'breadcrumbs' => 'var(--bs-gray-200)',
                            'breadcrumbsDark' => 'var(--bs-gray-800)',
                        ],
                        'customCSSFile' => null,  // defaults to null, i.e. no custom CSS file
                    ],
                ],
            ])));

* The mandatory ``target`` key specifies the target directory to place the report files.
* The HTML report is heavily colour-coded format using red for low coverage, amber/yellow for a medium amount of
  coverage and green for high coverage. If desired, the thresholds for each colour can be configured via
  ``lowUpperBound`` and ``highLowerBound``, and the precise colours used via the ``colors`` key. Further customisation
  may be done via specifying a custom CSS file

  .. note::
    The ``colors`` and ``customCSSFile`` settings are only available from php-code-coverage v10

(Open)Clover
^^^^^^^^^^^^
Originating from the Java world, Clover-format reports are a standard way of exchanging coverage data
between tools. It is configured by setting the ``openclover`` or ``clover`` key. The default values are outlined below:

.. code:: php

    use Behat\Config\Config;
    use Behat\Config\Extension;
    use Behat\Config\Profile;
    use Behat\Config\Suite;
    use DVDoug\Behat\CodeCoverage\Extension as CodeCoverageExtension;

    return (new Config())
        ->withProfile((new Profile('default'))
            ->withExtension(new Extension(CodeCoverageExtension::class, [
                'reports' => [
                    'openclover' => [
                        'target' => '<file>',  // no default value, you must specify
                        'name' => '',
                    ],
                    'clover' => [
                        'target' => '<file>',  // no default value, you must specify
                        'name' => '',
                    ],
                ],
            ])));

* The mandatory ``target`` key specifies the destination filename to use for the report. The reports are in XML format,
  an ``.xml`` file extension is suggested.
* Optionally, you can configure the name of your project via the ``name`` key.


Cobertura
^^^^^^^^^
Also originating from the Java world, Cobertura-format reports are becoming a standard way of exchanging coverage data
between tools. It is configured by setting the
``cobertura`` key. The default values are outlined below:

.. code:: php

    use Behat\Config\Config;
    use Behat\Config\Extension;
    use Behat\Config\Profile;
    use Behat\Config\Suite;
    use DVDoug\Behat\CodeCoverage\Extension as CodeCoverageExtension;

    return (new Config())
        ->withProfile((new Profile('default'))
            ->withExtension(new Extension(CodeCoverageExtension::class, [
                'reports' => [
                    'cobertura' => [
                        'target' => '<file>',  // no default value, you must specify
                    ],
                ],
            ])));

* The mandatory ``target`` key specifies the destination filename to use for the report. The reports are in XML format,
  an ``.xml`` file extension is suggested.

Crap4j
^^^^^^
An older, discontinued tool from the Java world. You can generate Crap4j-compatible reports by setting the ``crap4j``
key. The default values are outlined below:

.. code:: php

    use Behat\Config\Config;
    use Behat\Config\Extension;
    use Behat\Config\Profile;
    use Behat\Config\Suite;
    use DVDoug\Behat\CodeCoverage\Extension as CodeCoverageExtension;

    return (new Config())
        ->withProfile((new Profile('default'))
            ->withExtension(new Extension(CodeCoverageExtension::class, [
                'reports' => [
                    'crap4j' => [
                        'target' => '<file>',  // no default value, you must specify
                        'name' => '',
                        'threshold' => 30,
                    ],
                ],
            ])));

* The mandatory ``target`` key specifies the destination filename to use for the report. The reports are in XML format,
  an ``.xml`` file extension is suggested.
* Optionally, you can configure the name of your project via the ``name`` key.

Serialized ".cov"
^^^^^^^^^^^^^^^^^
A Serialized ".cov" report is a raw serialisation of internal php-code-coverage state, allowing for full fidelity of data to be
preserved. They can be manipulated by the `phpcov`_ tool, for instance to combine reports from multiple testing tools.
You can generate ".cov" reports by setting the ``serialized`` key.

.. code:: php

    use Behat\Config\Config;
    use Behat\Config\Extension;
    use Behat\Config\Profile;
    use Behat\Config\Suite;
    use DVDoug\Behat\CodeCoverage\Extension as CodeCoverageExtension;

    return (new Config())
        ->withProfile((new Profile('default'))
            ->withExtension(new Extension(CodeCoverageExtension::class, [
                'reports' => [
                    'serialized' => [
                        'target' => '<file>',  // no default value, you must specify
                        'includeGitInformation' => false,
                    ],
                ],
            ])));

* The mandatory ``target`` key specifies the destination filename to use for the report. The reports are actually PHP,
  but a ``.cov`` file extension is customary.
* ``includeGitInformation`` is applied when php-code-coverage 14 is installed. The php-code-coverage 12 PHP report
  has no equivalent setting.

JSONL
^^^^^
The JSONL report is intended for tooling that works on source code. It writes a directory containing
``meta.json``, ``coverage.jsonl`` and ``tests.jsonl``. It is configured by setting the ``jsonl`` key.
The default values are outlined below:

.. code:: php

    use Behat\Config\Config;
    use Behat\Config\Extension;
    use Behat\Config\Profile;
    use Behat\Config\Suite;
    use DVDoug\Behat\CodeCoverage\Extension as CodeCoverageExtension;

    return (new Config())
        ->withProfile((new Profile('default'))
            ->withExtension(new Extension(CodeCoverageExtension::class, [
                'reports' => [
                    'jsonl' => [
                        'target' => '<directory>',  // no default value, you must specify
                        'gapsOnly' => false,
                    ],
                ],
            ])));

* The mandatory ``target`` key specifies the target directory to use for the report.
* If ``gapsOnly`` is ``true``, ``coverage.jsonl`` lists only what is not covered.

  .. note::
    The JSONL report is generated when php-code-coverage 14.4 or later is installed. ``gapsOnly`` is
    applied from php-code-coverage 14.6. On earlier supported versions the ``jsonl`` key is accepted
    and no JSONL report is written; on 14.4 and 14.5 the full JSONL report is written and
    ``gapsOnly`` is ignored.

PHPUnit XML
^^^^^^^^^^^
You can generate PHPUnit XML reports by setting the ``xml`` key.

.. code:: php

    use Behat\Config\Config;
    use Behat\Config\Extension;
    use Behat\Config\Profile;
    use Behat\Config\Suite;
    use DVDoug\Behat\CodeCoverage\Extension as CodeCoverageExtension;

    return (new Config())
        ->withProfile((new Profile('default'))
            ->withExtension(new Extension(CodeCoverageExtension::class, [
                'reports' => [
                    'xml' => [
                        'target' => '<directory>',  // no default value, you must specify
                        'includeSource' => true,
                    ],
                ],
            ])));

* The mandatory ``target`` key specifies the target directory to use for the report.
* ``includeSource`` controls whether the source code of covered files is written into the report. It defaults to
  ``true``. Setting it to ``false`` omits the ``<source>`` element and reduces the size of the generated XML files.

.. _phpcov: https://github.com/sebastianbergmann/phpcov

Branch and path coverage
------------------------
When using Xdebug as a coverage driver, it has the ability to generate branch and path coverage data as well as the
traditional line-based data. More information on this topic is available at `https://doug.codes/php-code-coverage`_.

.. code:: php

    use Behat\Config\Config;
    use Behat\Config\Extension;
    use Behat\Config\Profile;
    use Behat\Config\Suite;
    use DVDoug\Behat\CodeCoverage\Extension as CodeCoverageExtension;

    return (new Config())
        ->withProfile((new Profile('default'))
            ->withExtension(new Extension(CodeCoverageExtension::class, [
                'branchAndPathCoverage' => true,
            ])));

By default ``branchAndPathCoverage`` is true when running under Xdebug, false otherwise. Collecting this data requires
Xdebug to stay loaded, so run Behat with ``--xdebug`` as described under Driver.

.. _`https://doug.codes/php-code-coverage`: https://doug.codes/php-code-coverage

Caching
-------
Since analysing source code files to generate coverage reports is computationally expensive, Behat Code Coverage
makes use of a cache to ameliorate this.

.. code:: php

    use Behat\Config\Config;
    use Behat\Config\Extension;
    use Behat\Config\Profile;
    use Behat\Config\Suite;
    use DVDoug\Behat\CodeCoverage\Extension as CodeCoverageExtension;

    return (new Config())
        ->withProfile((new Profile('default'))
            ->withExtension(new Extension(CodeCoverageExtension::class, [
                'cache' => '<directory>',
            ])));

The default ``cache`` directory is ``sys_get_temp_dir() . '/behat-code-coverage-cache'``. You may wish to relocate this
this to be inside your project workspace.

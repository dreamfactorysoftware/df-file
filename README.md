## DreamFactory File Service

> **Note:** This repository contains the file service features of the DreamFactory platform. If you want the full DreamFactory platform, visit the main [DreamFactory repository](https://github.com/dreamfactorysoftware/dreamfactory).

## Overview

DreamFactory is a secure, self-hosted enterprise data access platform that provides governed API access to any data source, connecting enterprise applications and on-prem LLMs with role-based access and identity passthrough.

## Documentation

Documentation for the file service features can be found on the [DreamFactory wiki](http://wiki.dreamfactory.com/DreamFactory/Features/Files).

## Installation

Edit your project’s composer.json to require the following package.

	“require”:{
		"dreamfactory/df-file": "~0.6.0"
	}

## Local file storage while all scripting is off

With `DF_SCRIPTING_DISABLE=all` (or `true`, `1`, `yes`, `on`), the root folder of a local file service must be inside
the storage folder (for example `app`, the default, or `logs`). A root folder elsewhere, also through a symbolic link,
is refused with a 503 when the service is saved and when it starts, and `DF_FILE_ALLOW_APPLICATION_DIRECTORIES` does
not apply. With the setting unset, or naming only some engines, local file services work as before.

## Feedback and Contributions

* Feedback is welcome in the form of pull requests and/or issues.
* Contributions should generally follow the strategy outlined in ["Contributing to a project"](https://help.github.com/articles/fork-a-repo#contributing-to-a-project)
* All pull requests must be in a ["git flow"](https://github.com/nvie/gitflow) feature branch and formatted as [PSR-2 compliant](http://www.php-fig.org/psr/psr-2/) to be considered.

### License

The DreamFactory scripting script repository is open-sourced software available for use under the [Apache Version 2.0 license](http://www.apache.org/licenses/LICENSE-2.0).

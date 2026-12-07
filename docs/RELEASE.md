# Release policy

## Version status

- `0.6.0` is the latest published GitHub Release.
- `0.7.0-dev` is the current development version on the `main` branch.
- The `VERSION` file tracks the development build and must not be interpreted as proof that a matching GitHub Release exists.

## Validation

The `.github/workflows/validate.yml` workflow runs on pushes and pull requests to `main`. It checks PHP and JavaScript syntax. A successful syntax check does not replace installation or functional testing.

GitHub Pages is the project's informational landing page; its deployment status is independent of the PHP application and release ZIP.

## Publishing

The `.github/workflows/build-release.yml` workflow is manual-only. It packages the current source as `Fastilie-v0.7.zip` and `Fastilie-latest.zip`, then publishes or updates the `v0.7.0` GitHub Release.

**Do not run this workflow yet.** Publish 0.7.0 only after the installation and core flows have been tested on a real cPanel environment and the release package has been reviewed.

## Current release

[Fastilie v0.6.0](https://github.com/amirfarmani/Fastilie/releases/tag/v0.6.0) is the latest published release. It predates the automatic HTML scanner and mapping editor on the current `main` branch.

# Release packaging

The current `main` branch contains the Fastilie 0.7.0 development build. It is **not published as a GitHub Release yet**.

## Validation
The `.github/workflows/validate.yml` workflow runs on pushes and pull requests to `main`. It checks PHP syntax and JavaScript syntax.

## Publishing
The `.github/workflows/build-release.yml` workflow is manual-only. It packages the current source as:
- `Fastilie-v0.7.zip`
- `Fastilie-latest.zip`

It publishes or updates the `v0.7.0` GitHub Release only when manually dispatched. Do not run that workflow until the installation, upload/import, and deployment flows have been fully tested.

## Current release
The latest published release remains [Fastilie v0.6.0](https://github.com/amirfarmani/Fastilie/releases/tag/v0.6.0). Its package does not include the current 0.7.0 development changes.

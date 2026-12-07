# Automated release packaging

The GitHub Actions workflow at `.github/workflows/build-release.yml` builds installation ZIP archives from the tracked source files and publishes them as the GitHub release assets for **v0.6.0**.

The workflow runs on pushes to `main` and can also be started manually from the Actions tab when workflow dispatch is available.

The generated archives are:
- `Fastilie-v0.6.zip`
- `Fastilie-latest.zip`

The archive is built from the repository contents, excluding documentation, repository metadata, and the workflow itself. A successful `unzip -t` check is required before publishing.

# Repository and container image migration

Clubarr-next was transferred to the Clubarr organization and renamed to Clubarr. The product repository is now [Clubarr/Clubarr](https://github.com/Clubarr/Clubarr); its original history, releases and issues are retained.

## Existing installations (including Unraid)

Old image: `ghcr.io/lolles1911/clubarr-next:beta`.
New image: `ghcr.io/clubarr/clubarr:beta`.

Do not switch until a new tagged release has passed CI, the release workflow and anonymous registry checks for AMD64 and ARM64. Old image tags do not automatically follow GitHub repository redirects. There is no automatic registry migration or dual publication in this change. An installation using the old update-check endpoint may stop receiving notifications because the app deliberately does not follow redirects.

1. Back up the entire existing config directory while Clubarr is stopped, including its encryption key, and make a separate supported backup of any external database. Record the current image digest, config mount, environment, ports and network. Keep the previous image available.
2. In Unraid, edit the existing container and change only Repository to the new beta image. Preserve the existing container name, `/config` host path (often `/mnt/user/appdata/clubarr-next`), PUID/PGID, APP_URL, database configuration, ports and network. In Compose, change only image; retain the existing service and volume mappings. Do not run both containers against the same data.
3. Pull and recreate/start the existing container. Verify health, version, login, existing members, integrations and encrypted settings. Check for any pending migrations. For rollback, use the previous verified image and matching pre-update backup if the schema changed; never regenerate the key.

New installs use the new image and canonical repository links. The default example config path is retained to avoid accidental data loss. The new image must be published before the revised template can be used.

## Maintainers: first new namespace release

- Verify organization package write permissions for the repository workflow and that the package is linked to Clubarr/Clubarr.
- GitHub Container Registry may create the first package as private. Set the intended official package visibility to public in the organization package settings; never expose a private development image or credentials. Rerun verification if necessary; do not move a released tag.
- Verify anonymous image manifest resolution after signing out and both architecture manifests. Existing release smoke tests migrate a disposable legacy installation and check its user and encryption key.
- CI/release workflow uses repository variable `CLUBARR_UPGRADE_IMAGE`, defaulting to the legacy beta. Keep it until the new package is available and the upgrade path has been verified, then point it to the last verified canonical beta or an immutable digest.
- Retain the old package and its published tags for rollback and existing users. Any temporary dual-publication bridge requires explicit legacy-package permissions and separate approval; do not assume organization GITHUB_TOKEN can write personal packages.
- Current beta/dev tag behavior is unchanged by this repository migration. Stable/latest/develop/release-channel policy is separate work.

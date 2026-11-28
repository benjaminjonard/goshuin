# Changelog
All notable changes to this project will be documented in this file.

## [1.1.0] / 2026-11-28
:warning: APP_SECRET and DB_* env vars are now mandatory in Docker, the container won't start without them

### Miscellaneous
- Update to PHP 8.6 and Symfony 8.2 (benjaminjonard)
- Update PHP and JS dependencies, including Symfony CVE fixes (benjaminjonard)
- Migrate from Webpack Encore to Reprise (benjaminjonard)
- Docker container doesn't require root permissions anymore (benjaminjonard)
- Make APP_SECRET and DB_* env vars mandatory in Docker (benjaminjonard)
- Rebuild the latest release image when the FrankenPHP base image is updated (benjaminjonard)

## [1.0.3] / 2026-09-02
### Features
- Add statistics page (benjaminjonard)

### Miscellaneous
- Update PHP and JS dependencies (benjaminjonard)

## [1.0.2] / 2026-08-27
### Features
- Add japanese language support (benjaminjonard)

### Miscellaneous
- Add Crowdin to handle translations (benjaminjonard)

## [1.0.1] / 2026-08-18
### Fixes
- Fix name detection in texts (benjaminjonard)
- Fix menu icon on mobile (benjaminjonard)
- Improve some pages on mobile (benjaminjonard)

### Miscellaneous
- Update icon for users menu (benjaminjonard)
- Update forms input order (benjaminjonard)

## [1.0.0] / 2026-08-17
- Initial release (benjaminjonard)

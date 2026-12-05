# Lemmon Validator

PHP validation library inspired by Valibot and Zod. Type-safe, fluent API for primitives, arrays, and objects.

## Project Context

Core validation logic lives in `src/Lemmon/Validator/`. Tests in `tests/` follow `<Subject>Test.php` naming. Key project files:

- `llms.txt` - Technical spec for external/consumer use and the authoritative description of runtime behavior (null handling, coercion, pipeline order, transformation types, error structure); read it before changing behavior
- `ROADMAP.md` - Single source of truth for planned and considered work (v1.0 path, post-1.0, not planned)
- `CHANGELOG.md` - Completed work

## Design Notes

- `ValidationError` is the source of truth for structured errors; `ValidationCode` is the stable-code catalog.
- `PipelineStep` and `PipelineContext` are internal, not public API.
- `MixedValidator` is the type-agnostic base the static combinators (`allOf`, `anyOf`, `not`) build on.
- Compose behavior with `satisfies()` rather than adding new validator types; users subclass a concrete validator only when they need their own fluent methods (see `docs/guides/custom-validation.md`).

## Build, Test, and Development Commands

- `composer check` - Run all checks (platform, format, lint, Prettier, test, analyze); run before finishing any change
- `composer format` / `npm run format` - Mago for PHP; Prettier for YAML, JSON, Markdown

`config.platform.php` is set to `8.3.0` so dependency resolution targets PHP 8.3; `composer update`/`install` will not add packages that require PHP above 8.3.

When updating dependencies, raise each dev constraint (`require-dev` in `composer.json`, `devDependencies` in `package.json`) that names a minor version to the installed minor (e.g. `^4.3` → `^4.7`, not `^4.7.8`); leave major-only constraints like `^1` as they are. Then run `composer update --lock` (or `npm install`) to refresh the lock. Dev constraints never reach consumers, so their floors can follow what's tested. Don't raise `require` floors as part of a routine update: they narrow what consumers can install.

## Coding Style & Formatting

PSR-12 for PHP. Add PHPDoc where behavior is non-obvious. Stick to ASCII punctuation in PHP code (e.g. `--`, not an em dash); Markdown and other docs may use proper typographic characters.

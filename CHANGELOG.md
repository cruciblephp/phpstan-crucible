# Changelog

Every release, as it ships.

## v1.0.0 — 2026-11-08

- Added `sensitiveParameter.logged`: a parameter marked `#[\SensitiveParameter]` that reaches the message or the context of any PSR-3 logger, followed through copies, concatenation, interpolation, `??`, `?:`, `match`, casts, array values and the formatting functions, by position or by named argument; a comparison, `isset()`, `empty()`, `count()` or any other call of it is not the value, and an assignment that always runs replaces it
- Added `coverage.untestedMethod`: a method with executable lines that no test covers, read from the Clover XML any runner writes (PHPUnit, Pest, Crucible) or from Crucible's `coverage-lines.json`; a file edited since the coverage was written is not judged, and a trait's method is reported once, by the trait
- Added `observedType.iterableValue`: an array or iterable whose docblock names no value type, with the type the tests passed or returned, read from Crucible's `observed-types.json`
- Added re-analysis from PHPStan's result cache when a coverage or observed-types file is written, changed or removed, including one configured before it first exists

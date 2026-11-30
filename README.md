# phpstan-crucible

PHPStan rules for code under test. They need no particular test runner and do not install one: one reads your code, as any PHPStan rule does, and one reads the Clover coverage PHPUnit and Pest already write. [Crucible](https://github.com/cruciblephp/crucible) is one more source of data, never a requirement.

| Rule | Reads | Works with |
|---|---|---|
| [`sensitiveParameter.logged`](#a-sensitive-parameter-never-reaches-a-log) | your code | any PSR-3 logger |
| [`coverage.untestedMethod`](#a-method-no-test-covers) | Clover XML, or Crucible's cache | PHPUnit, Pest, Crucible, any runner that writes Clover |
| [`observedType.iterableValue`](#the-type-an-arrays-docblock-leaves-out) | Crucible's `observed-types.json` | Crucible's `--observe-types` |
| [`crucible.foreignName`, `crucible.undeclaredName`](#a-name-another-package-owns) | Crucible's `declared-names.json` | Crucible 2 |

## Where the data comes from

Each rule that reads data has a `path`. Its default, `auto`, reads Crucible's cache,
`.crucible.cache`, when the project has Crucible: its Composer lists `cruciblephp/crucible`, or
the directory exists. Without Crucible, `auto` is off, as `path: null` is. Any other value names
the file, or a directory holding it.

A source the rule cannot use is said, once per analysis, never left silent: missing
(`crucible.dataMissing`), unreadable or of a format version this package does not know
(`crucible.dataUnreadable`), or coverage older than files it describes (`crucible.coverageStale`).
PHPStan reports an error only in a file that exists, so a missing source is reported on the
project's `composer.json`, with the missing path in the message. Only a source turned off is
silent.

## Install

```bash
composer require --dev cruciblephp/phpstan-crucible
```

With [phpstan/extension-installer](https://github.com/phpstan/extension-installer) the rules load by themselves. Without it, include the extension in `phpstan.neon`:

```yaml
includes:
    - vendor/cruciblephp/phpstan-crucible/extension.neon
```

Requires PHP 8.3 and PHPStan 2.3.2. Its only dependency is PHPStan.

## A sensitive parameter never reaches a log

PHP 8.2's `#[\SensitiveParameter]` keeps a value out of stack traces. A log line puts it back in a file. This rule reports a parameter marked with it that reaches the message or the context of any PSR-3 logger: Monolog, Laravel's, or your own `Psr\Log\LoggerInterface`.

```php
public function attempt(string $user, #[\SensitiveParameter] string $password): void
{
    $this->logger->warning('login failed', ['user' => $user, 'password' => $password]);
}
```

```
Parameter $password is marked #[\SensitiveParameter] and reaches the context of warning().
💡 Log a reference to it instead, or leave it out of the log.
🪪 sensitiveParameter.logged
```

The value counts where it flows as it is:

- concatenated, interpolated, or as a branch of `??`, `?:` or `match`;
- cast to a string, an int or an array, or as an element or property of it;
- as an array value of the context (an array key is a name, not a value);
- through `sprintf()`, `vsprintf()`, `implode()`, `join()`, `json_encode()`, `var_export()`, `print_r()`, `serialize()`, `strval()` or `trim()`;
- copied into another variable first, `$copy = $password`, or appended to one, `$line .= $password`.

Anything that only looks at the value yields something else and is not reported: a comparison (`$password !== null`), `isset()`, `empty()`, `!`, a `(bool)` cast, `count()`, `hash('sha256', $password)`, `strlen($token)`, or any other call.

An assignment of something else replaces the value when it is a statement of the function body itself, the one that always runs. Inside a branch or a loop it may not have run, and the value is still followed. Arguments are read by name when they are named, `info(context: [...], message: '...')`, and a nullable logger counts as the logger it is.

A closure's own sensitive parameters count, and so do the ones it captures with `use`; an arrow function sees those of the function it is written in.

### Not covered here

How a logger is called is checked by [staabm/phpstan-psr3](https://github.com/staabm/phpstan-psr3) (interpolated variables in the message) and [sfp-phpstan-psr-log](https://packagist.org/packages/struggle-for-php/sfp-phpstan-psr-log) (placeholders against context keys, the `exception` key). This rule answers a different question: whether the value the language already marks as secret is written down.

## A method no test covers

With Crucible, `auto` reads its coverage. Otherwise, point the rule at the coverage your test runner already writes, and every method with executable lines that no test covers is reported:

```yaml
parameters:
    crucibleCoverage:
        path: build/clover.xml
```

```bash
vendor/bin/phpunit --coverage-clover build/clover.xml   # or: vendor/bin/pest --coverage-clover build/clover.xml
vendor/bin/phpstan analyse
```

```
Method App\Cart::clear() is not covered by any test.
🪪 coverage.untestedMethod
```

Any runner that writes Clover XML works. Clover counts what the runner credits to each test, so with PHPUnit's and Pest's `#[CoversClass]` a method only another class's tests run is not covered. [Crucible](https://github.com/cruciblephp/crucible) also writes `.crucible.cache/coverage-lines.json` on every `--coverage` run: it records what each test ran, whatever it declares to cover. Point the rule at the directory (`path: .crucible.cache`) to read it. The format is specified in Crucible's [spec/cache-formats.md](https://github.com/cruciblephp/crucible/blob/main/spec/cache-formats.md), so any tool can write it.

A file whose lines may have moved since the coverage was written is not judged, never reported on its old line numbers, and the files left out are counted in one `crucible.coverageStale` error. Crucible's map records each file's hash; a Clover file older than the source is not trusted for it. Abstract methods and methods with no executable line are not judged. A trait's method is reported once, under the trait's name, however many classes use it.

The analysis depends on the coverage file: a new one re-analyses the files it describes, even from PHPStan's result cache, and so does one written after it was configured.

With `crucibleCoverage.path: null`, or `auto` in a project without Crucible, the rule does nothing.

## The type an array's docblock leaves out

PHPStan asks for an array's value type (`missingType.iterableValue`) and cannot say what it is when the data comes from `json_decode()`, a database or a framework. A test run has seen it. `crucible --observe-types` writes what every function received and returned to `.crucible.cache/observed-types.json` (format in [spec/cache-formats.md](https://github.com/cruciblephp/crucible/blob/main/spec/cache-formats.md)); point this rule at it:

```yaml
parameters:
    crucibleObservedTypes:
        path: .crucible.cache
```

```
Parameter $rows of App\Report::render() names no value type; the tests passed non-empty-list<array{id: positive-int}>.
💡 @param non-empty-list<array{id: positive-int}> $rows
🪪 observedType.iterableValue
```

Only a slot PHPStan itself would call untyped is answered: an `array` or `iterable` whose value type no docblock states, the method's own or one it inherits, and only with the types the tests were seen passing or returning. What the tests saw is evidence, not the contract: widen it where the code takes more than the tests send.

With `crucibleObservedTypes.path: null`, or `auto` in a project without Crucible, the rule does nothing.

## A name another package owns

Crucible 2 answers PHPUnit's and Mockery's class names only when `crucible.php` declares them,
and only for vendor code the project cannot edit: a framework's base class, say. Every Crucible
run writes what is declared to `.crucible.cache/declared-names.json`, with each declaration's map.
This rule reads it, so an editor running PHPStan shows on the line what `crucible doctor` reports:

```php
use PHPUnit\Framework\TestCase;   // declared: for vendor code only

\Mockery::mock(Cart::class);      // not declared, and Mockery is not installed
```

```
PHPUnit\Framework\TestCase is answered by Crucible for vendor code only (->phpunitCompatibility()).
💡 Import LucianoPereira\Crucible\Framework\TestCase instead; crucible migrate-names --auto-fix rewrites it.
🪪 crucible.foreignName

Mockery is answered by Crucible only when crucible.php declares ->mockeryCompatibility().
💡 Declare ->mockeryCompatibility() for code you cannot edit; your own code imports LucianoPereira\Crucible\Double\Mockery\MockeryApi.
🪪 crucible.undeclaredName
```

An undeclared name that an installed package declares is that package's, and is not reported.
The analysis depends on the file, so a changed declaration re-judges every file. With
`crucibleDeclaredNames.path: null`, or `auto` in a project without Crucible, the rule does nothing.

## Development

```bash
composer check   # Pint, Rector, PHPStan max with strict and deprecation rules, the suite
```

The suite runs the real PHPStan binary over fixtures and reads back its JSON, as a project would run it.

## License

MIT

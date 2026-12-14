# Lemmon Validator — Roadmap

Single source of truth for planned and considered work. Completed work lives in `CHANGELOG.md`.

## Philosophy

- **The `pipe()`/`transform()` model with coercion is the core value to protect.** It is the library's defining feature; weigh every change first against whether it keeps that flow clean and pleasant to use, and never trade its ergonomics away for other goals.
- **Extensibility over reinvention** — integrate external libraries via `transform()`/`satisfies()` rather than rebuilding every helper.
- **Validate first, then transform.**
- **Fail closed, stay simple.** When input is ambiguous or suspicious, reject it. A validation failure on an odd input is an acceptable outcome; a clever mechanism that tries to rescue every conceivable input is not, because that mechanism becomes its own source of bugs. This applies to the roadmap too: an open question is settled by rejecting the dubious case or by confirming and documenting today's behavior, and only rarely by adding machinery.
- **Mutable fluent API by design** — chained calls mutate and return the same instance (like Laravel's query builder); use `clone()` to fork a configured validator. This is a settled decision and is not revisited for v1.0.

## Current behavior

- Optional by default (null allowed unless `required()`); form-safe coercion (empty string → null, not `0`/`false`); pipeline order guaranteed; fail-fast per field; schema validation aggregates errors across fields.
- Type factories are strict unless coercion is enabled: `isInt()` accepts integers, `isFloat()` accepts finite floats and integers (PHP's own `strict_types` int-to-float widening, so JSON's `1` is accepted; JSON's `1.0` decodes to a float, which `isInt()`, `isBool()`, and `isString()` reject even with `coerce()`), `isArray()` accepts lists, `isAssociative()` accepts non-list arrays (plus the ambiguous empty array), and `isObject()` accepts `stdClass`.
- Structured errors keep exact `int|string` path segments as their source of truth and derive the dotted `getPath()` view. String path filters remain convenient; segment-list filters are available when keys contain dots, are empty, or must distinguish an integer index from a numeric string key.
- Rules skip `null`; validators used as operands (`satisfies()`, combinators, `contains()`) are pass/fail checks that never change the value; `default()` values are returned as given. These are documented as they behave today and are among the decisions listed below.

## Where v1.0 stands

As of v0.19.0 the code is in release shape: the full check suite is green, the deprecated aliases are gone, the structured error model, `strict()`, and `isInstance()` have landed, and the documentation describes the behavior the code actually has.

What separates 0.19 from 1.0 is not missing code but **unsettled contract**. A documentation audit after 0.19 found a number of places where the documented promise and the implemented behavior had drifted apart. The documentation now states the implemented behavior; each such place is recorded below as a decision, because "document it" and "change it" are both still possible until the freeze and only one of them is possible after it.

There is no target date. Building features has repeatedly uncovered underlying problems (structured errors led to exact path segments; stricter coercion led to the container empty-string rule), and 0.x is where those fixes are still cheap. v1.0 waits until real use stops turning up such problems. The plan below is an order of work, not a schedule.

## Exit criteria for v1.0

- [x] Every decision in Phase 1 is closed: either implemented, or explicitly confirmed as the 1.0 behavior and covered by a test that pins it.
- [ ] The Phase 2 composition features are built, or consciously deferred with a note on why they cannot force a breaking change later.
- [ ] Every class, trait, and protected member in `Lemmon\Validator` is either part of the documented public API or marked `@internal` (Phase 3).
- [ ] A written stability policy states what a 1.x release may and may not change (Phase 3).
- [ ] Documentation examples are executed in CI, so they cannot drift again (Phase 4). The other Phase 4 items are useful but do not gate the release.
- [ ] A release candidate has run in the production consumers for a full release cycle without requiring a breaking fix (Phase 5).

## Phase 1 — Settle the contract

Each item lists the behavior today, why it must be settled before the freeze, and a recommendation. Items are ordered by how much integrators will build on them.

Every item closes in one of two ways: **reject the dubious input**, or **confirm today's behavior** and pin it with a test. Rejecting is also the safe direction for versioning: loosening a rule in 1.x is backward compatible, tightening one is a breaking change. An item that seems to need a new mechanism is a signal to pick the simpler of those two outcomes instead.

To keep this from turning into an open-ended audit: an item is done once it has a decision and a pinning test, and a new item is added only for behavior reproducible with realistic input. Wording problems in the docs are fixed in the docs and do not reopen the contract.

### 1.1 `pipe()` type contract — decided

- **Same type, enforced as a developer error.** Each `pipe()` step must return the same kind of value it received (string, int, float, bool, array, or object), or `null` ("nothing left"; `required()` then fails). A float step's int result (`max($v, 0)`) is widened back to float, as `strict_types` widens int to float; an int step's float result (`$n / 2`, overflow) is a type change, so an `isInt()` chain always returns an int. A list and a map are both arrays, and any object counts as an object. A type change is a bug in the schema, not in the input, so it throws `LogicException` out of `validate()` and `tryValidate()` rather than an `INVALID_TYPE` sent to the client.
- **Checked per step, no type tracking.** Each step is compared with its own input, so after a `transform()` the next `pipe()` works with whatever the transform returned. The internal `PipelineContext`, and the `getValidatorType()` hook that seeded it, are removed.
- **Lists stay lists, without losing keys.** A step that receives a list and returns an array whose keys are all integers is reindexed. A non-empty list that comes back with a string key throws, because the same step on numeric data would look like a sparse list and lose its keys; maps are built in `transform()` (the same rule 1.5 applies to `isArray()->coerce()`). Schema validators (`isAssociative()`, `isObject()`) never reindex, because their integer keys are field names; that also keeps a map emptied by a `transform()` from being mistaken for a list.
- **Input-dependent results: validate first.** A step whose result type depends on the input (`createFromFormat()` or strict `base64_decode()` returning `false`) throws on bad input, and so does int arithmetic that overflows to a float; the input is validated or bounded first. This is the existing "validate first, then transform" contract, not a new rule: the docs show the rule to put in front, and a test pins both outcomes.
- **Done when:** the contract is pinned by tests (done) and the docs drop the "open decision" warning (done). Lands in 0.20.

### 1.2 Extension contract (subclassing) — decided

- **One supported pattern: confirmed.** Subclass a concrete validator and build fluent helpers from its public methods (`satisfies()`, `pipe()`, `transform()`, the built-in rules), returning `static`. Factory functions remain the first recommendation. The `FieldValidator` class docblock, the custom-validation guide, the README, and `llms.txt` state the same rule.
- **Protected members: `@internal`.** Every protected property and method, including the concrete validators' `validateType()`/`coerceValue()` overrides, is marked `@internal` and may change in any release, so the internal throw-based protocol stays free to change after 1.0. `validate()`/`tryValidate()` became `final` with 1.4.
- **Custom types: not supported.** Extending `FieldValidator` directly with its own `validateType()` is not a supported pattern; use `isInstance()` for a class type or `satisfies()` on an existing validator.
- **Return types: `static` everywhere.** The fluent methods of `FieldValidator`, `in()`, `items()`, and `filterEmpty()` declared `self`; they now declare `static`, like the rest. Lands in 0.20.
- **Was:** the guide showed subclassing a concrete validator while the README said subclasses were unnecessary, protected hooks were undocumented contract, and fluent return types mixed `self` and `static`.
- **Done when:** the guide, README, and class docblocks state the same rule (done), and return types are uniform (done).

### 1.3 Error contract — decided

Codes, param names, and the JSON shape become integration contracts at 1.0. The catalog is documented in `docs/guides/error-handling.md`. Each point is now decided; the breaking ones land in 0.20:

- **Code naming: confirmed, with the rule written down.** A length or size bound names the type it measures (`STRING_TOO_SHORT`, `NUMBER_TOO_SMALL`, `ARRAY_TOO_FEW_ITEMS`), because the same bound means characters, magnitude, or items depending on the type. Every other code names only the check (`EMAIL`, `GREATER_THAN`, `NOT_EMPTY`), so `NOT_EMPTY` stays shared by strings and arrays. Renaming codes would break every consumer's code-to-message map for no gain.
- **`INVALID_TYPE` params.** Resolved by 1.7: every `INVALID_TYPE` carries `expected` only.
- **`expected` vocabulary: closed.** `string`, `int`, `float`, `bool`, `list` (`isArray()`, for a non-array and a non-list array alike), `map` (`isAssociative()`), `object` (`isObject()`), or the class name (`isInstance()`). This replaces `array`, `indexed_array`, `associative_array`, and `stdClass`.
- **Numeric family: aliases.** `positive()` and `negative()` are `gt(0)` and `lt(0)` and report `GREATER_THAN` / `LESS_THAN` with `threshold: 0`, as `nonNegative()` and `nonPositive()` already reported `gte(0)` / `lte(0)`. The `POSITIVE` and `NEGATIVE` codes are removed.
- **Param names: confirmed.** Inclusive bounds use `min`/`max`, exclusive comparisons `threshold`, and the rest (`length`, `divisor`, `variant`, `version`, `expected`, `allowed`, `value`, `field`, `others`, `key`, `format`, `pattern`) are each used for one meaning. Enum-valued params (`variant`, `version`) keep reporting the case name.
- **`segments` in the JSON shape: added.** `jsonSerialize()` emits `{path, segments, code, message, params}`, so API consumers can locate a field whose key contains a dot. Adding a field after 1.0 would change the serialized contract.
- **Operand errors: confirmed discarded.** `anyOf`/`allOf`/`not` report one `ANY_OF`/`ALL_OF`/`NONE_OF` error with empty params; `satisfies(validator)` reports one error with the caller's code and params (`CUSTOM` and none by default). The operand's own errors never appear. Carrying nested errors would need its own design (which branch, which paths) and can be added later under a new param without changing these codes.
- **Exception message: not contract.** `ValidationException::getMessage()` is a JSON dump for logs and may change; integrations read `getErrors()`.
- **Done when:** the code, `expected`, alias, and JSON-shape decisions are pinned by tests (done) and the 0.20 changelog carries the migration notes (done).

### 1.4 Rule context: `$key` and `$input` — decided

- **What rules receive: confirmed as "immediate parent, raw".** Rule callables receive `($value, $key, $input)`. `$input` is the immediate parent container (not the root payload), taken after the parent's own coercion and `filterEmpty()` but before any member is validated, so siblings are not coerced, transformed, validated, or defaulted. `$key` is the field name, the list index as a string, or `''` at the root. Schema-level rules already provide the validated view, so the raw view needs no second variant. Validator operands of `satisfies*()` and the static combinators pass the context through to their own rules; a `contains()` operand checks each item on its own and gets `''` and `null`. `tests/RuleContextTest.php` pins each of these.
- **Public signature: removed.** `validate()` and `tryValidate()` take only the value. No consumer passed `$key` or `$input`, and the `$key` argument never affected error paths, which suggested otherwise. Schemas, `items()`, and operands now use an internal `final protected` entry point, and `validate()`/`tryValidate()` are `final`: a nested validator no longer goes through them, so an override would apply at the root and be skipped when nested. Adding the parameters back in 1.x would be additive; removing them after 1.0 would not. Lands in 0.20.
- **Was:** the same two parameters were public on `validate()` and `tryValidate()`.
- **Done when:** the contract is pinned by tests (done) and the 0.20 changelog carries the migration note (done).

### 1.5 Coercion matrix — decided

The matrix is documented in `docs/getting-started/core-concepts.md#coercion-reference`. Coercion changed in five breaking ways in 0.17, so it was the area most recently in motion. Each edge is now decided; the breaking ones land in 0.20:

- **Booleans and floats in `isString()->coerce()`: rejected.** `false` became `''` and passed `required()`; a float rendered through PHP's `precision` ini setting, and its original spelling (`'1.10'`) was already lost. Only integers convert.
- **Whitespace-padded strings: trimmed by `isInt()`, `isFloat()`, and `isBool()`.** 0.20 rejected them in `isInt()` and `isFloat()` for consistency, but form input carries them (a pasted value, a line from `fgets()`), and since coercion runs before `pipe()` a schema had no way to trim them. Surrounding ASCII whitespace is now trimmed on the coercion path only, and a whitespace-only string becomes `null` like `''`. NUL bytes and non-breaking spaces still fail. Lands after 0.20 (#4).
- **Non-finite floats: rejected by `isFloat()`**, with or without `coerce()`, as `INVALID_TYPE` with `expected: float`, keeping the `expected` vocabulary closed. Both `'1e309'` under `coerce()` and `json_decode('1e309')` (which still returns `INF` before validation) are now rejected instead of validating as `INF`.
- **`isArray()->coerce()` on keyed arrays: reindexes only arrays whose keys are all integers** (sparse form rows such as `items[0]`, `items[2]`); an array with any non-numeric string key is rejected instead of losing its keys. PHP stores numeric-string keys as integers, so a map keyed by numeric IDs still reindexes; that case is documented (use `isAssociative()`), not detected. Scalar wrapping (`'x'` → `['x']`, including `false` and `0`) is kept: it is what makes `?tag=a` and `?tag[]=a&tag[]=b` validate alike.
- **`isBool()->coerce()` vocabulary: confirmed closed** at `true`/`on`/`1` and `false`/`off`/`0`, case-insensitive, plus the integers `1`/`0`. Floats (`1.0`, `0.0`) are no longer converted, matching `isInt()` and `isString()`, which also refuse floats. Adding `yes`/`no` later would be backward compatible.
- **Done when:** `tests/CoercionMatrixTest.php` pins every row of the matrix, including the rejected inputs (done), and the 0.20 changelog carries the migration notes.

### 1.6 Validators as operands — decided

- **Assertion semantics: confirmed**, including `Validator::anyOf()`. Pinned by `tests/ValidatorStaticCombinatorsTest.php` (validators as operands).
- **`contains()` and null items: rejected.** A null item, or one the operand turns into null, never counts as a match. The operand skipped null, so `contains(isString()->email())` accepted `[null]` unless the operand was `required()`. Lands in 0.20.
- **Was:** a validator passed to `satisfies()`, `satisfiesAny/All/None()`, `contains()`, or the static combinators is a pass/fail check. The outer value is returned unchanged, so `Validator::anyOf([Validator::isInt()->coerce()])->validate('5')` returns the string `'5'`. `required()` on an operand does not make the outer value required, because the outer rule is skipped for null; it still applies to what the operand itself evaluates (a null item under `contains()`, or a value the operand's own coercion turns into null).
- **Why now:** `anyOf()` is the natural way to express a union, and users will expect the matching branch's output (as Zod and Valibot unions return). Changing the return value after 1.0 is breaking.
- **Why assertion:** returning the matching branch's output would need rules for ties, ordering, and nested errors; a union that transforms is better written as an explicit `transform()` after the check.

### 1.7 Rule invocation — decided

- **Surplus arguments: confirmed.** Every rule is called with three arguments. PHP's built-in functions reject surplus arguments, so `satisfies('ctype_digit')` throws `ArgumentCountError`; wrapping a built-in in a closure is one line, and arity detection would add reflection for a convenience. `pipe('trim')` works because transformations pass one argument.
- **A rule given the wrong type: a developer error.** A rule whose parameter type rejects the value (a built-in rule or a typed `satisfies()` callable after a `transform()` that changed the type) throws `TypeError` out of `validate()` and `tryValidate()`, the same principle as 1.1. The stack-trace and message heuristic that turned such a `TypeError` into `INVALID_TYPE` is removed, and with it the `actual` param, so `INVALID_TYPE` always means the input failed the validator's own type check. Lands in 0.20.

### 1.8 `default()` semantics — decided

- **Returned as given: confirmed.** A default is not coerced, validated, or piped. On a schema validator `->default([])` yields `[]`, not the nested fields' defaults. A default also replaces an explicit `null`, not only a missing key. Pinned by `tests/FieldValidatorTest.php` (`default()` returns the value as given); no code change.
- Cascading nested defaults can be added later as a separate, additive method if a real config needs it; it does not require changing `default()`.

### 1.9 Smaller contract points — decided

- **`outputKey()` collisions: rejected.** Two fields resolving to the same output key (including an `outputKey()` that names another field's input key) throw `InvalidArgumentException` when the schema is built. The check is complete at construction, because the schema holds its own clones of the field validators. The same slot is also closed at runtime: `passthrough()` never copies an input key that names a schema output key, even when that field is absent. Both land in 0.20.
- **Settings vs. pipeline steps: confirmed.** `filterEmpty()` and `items()` always run before the pipeline, wherever they are chained. Making them ordered steps would add a second ordering model for no realistic gain.
- **Item paths after list preprocessing: confirmed.** `filterEmpty()` and `isArray()->coerce()` reindex the list before items are validated, so item error paths, `$key`, and `$input` refer to positions in the processed list: `['', 'bad']` with `filterEmpty()` reports the error at path `0`, and a sparse list (`[0 => 'a', 2 => 'bad']`) reports by position. Original keys are not tracked through the preprocessing; callers who need exact mapping leave `filterEmpty()` and array coercion off.
- **Exceptions from callables: confirmed.** A non-validation exception thrown by a `transform()`/`pipe()`/`satisfies()` callable propagates out of `validate()` and `tryValidate()`; it is never converted to a validation error. A `ValidationException` thrown by a callable (for example a nested `validate()`) is a validation failure. A `TypeError` from a rule given the wrong type propagates too (1.7), and so does the `LogicException` from a type-changing `pipe()` step (1.1).
- **`tryValidate()` result: confirmed.** `[true, output, []]` on success; on failure `[false, data, errors]`, where data is the input after the validator's own coercion, never partial output.
- **Format rules: confirmed.** `email()`, `url()`, `ip()`, `hostname()`, and `domain()` delegate to `filter_var()` and track PHP's behavior (not covered by semantic versioning, see 3.2); `url()` accepting any scheme is documented with a scheme-check example. Rules built on the library's own patterns (`uuid()`, `time()`, `hex()`, `base64()`) are covered: `UuidVariant::Any` accepts versions 1–7 and rejects the nil UUID, the max UUID, and version 8. Accepting those later is a loosening and stays backward compatible.
- **Done when:** each point is pinned by a test (done) and the 0.20 changelog carries the `outputKey()` migration note (done).

## Phase 2 — Features that stress the internals

These are additive in principle, but they exercise schema cloning, nested error paths, and validator composition harder than anything so far. Building them before the freeze lets any underlying problems they uncover be fixed while breaking changes are still cheap.

- **`partial()`, `pick()`, `omit()`, `merge()`** for schema variations (PATCH requests, API versioning). Open questions: does `partial()` only drop `required()`, or also suppress `default()` (a PATCH must not fill in defaults for fields the client did not send)? How does `merge()` resolve conflicting postures (`strict()` vs. `passthrough()`) and duplicate keys? These need read access to a schema's fields, which is private today.
- **`Validator::conditional($discriminator, [...])`** for polymorphic data (select a schema based on input). It depends on 1.4 (what the discriminator reads). Whether the selected branch produces the output is that new method's own contract; 1.6 keeps `anyOf()` as an assertion and does not constrain it. It is also the first-class answer to "required when", which rules cannot express because they skip null; today that is handled by a schema-level `satisfies()`.
- **`strictAll()`** — deferred until a real nested config needs it (the motivating config is flat, so `strict()` covers it). A recursive counterpart to `coerceAll()`, but not a straight copy: coercion has no opposite setting, while strictness does (`passthrough()`). Open question: when it reaches a nested schema that explicitly called `passthrough()` (e.g. opaque metadata via `isAssociative([])->passthrough()`), should it override that choice (breaking the author's intent) or respect it (each schema must then track whether its posture was set explicitly, state that `clone()` and the composition helpers would have to carry)? Settle alongside `merge()`, which faces the same posture-conflict question.

Minimum before 1.0: `partial()` and `conditional()` at least as working prototypes, because they are the two that can force changes to existing behavior. `pick()`/`omit()`/`merge()` may follow in 1.x if the prototypes show they need nothing new from the core.

## Phase 3 — Freeze the public surface

### 3.1 Namespace audit

- Mark implementation-only types `@internal` or remove them. `MixedValidator`, `PipelineStep`, and every protected member (1.2) already are; the traits (`NumericConstraintsTrait`, `AllowedValuesTrait`, `SchemaValidatorOptionsTrait`) are not.
- Decide `final` for classes that are not meant to be extended (`Validator`, `ValidationException`), consistent with 1.2.
- Keep the typing promise precise: Lemmon provides runtime validation and transformation. Because arbitrary `transform()` calls can change output type and validators are mutable, `validate()` and the data element of `tryValidate()` remain `mixed`; static schema-output inference is not part of the v1.0 contract.

### 3.2 Stability policy

Write a short policy, linked from the README, stating what semantic versioning covers:

- **Covered:** public classes and method signatures; error codes, param names, and the JSON error shape; the coercion matrix; pipeline ordering; null handling.
- **Not covered:** message wording; `@internal` types and protected members; the `ValidationException` message format; exact acceptance of format rules that delegate to PHP (`email()`, `url()`, `ip()`, `hostname()`, `domain()`), which may shift with PHP itself.

## Phase 4 — Verification

- **Executable documentation.** The post-0.19 audit found examples that returned different results than their comments claimed. Extract the PHP examples from `README.md`, `docs/`, and `llms.txt` (or mirror them as tests) and run them in CI.
- **Coercion matrix tests.** Done: `tests/CoercionMatrixTest.php` covers every row of the matrix in 1.5, including the rejected inputs.
- **Mutation testing pilot** over coercion, the null/default/required flow, and structured path aggregation before freezing their behavior.
- **Consumer-side static analysis.** PHPStan runs on `src` only. Add a small consumer fixture (fluent chains, subclass helpers, result handling) analysed at max level, so the typing experience integrators get is checked rather than assumed.
- **PHP matrix.** CI already covers PHP 8.3–8.5; keep it green through the release candidate. (A lowest-dependency job is unnecessary: the runtime depends only on PHP and `mbstring`.)
- **Performance baseline.** An informal measurement on v0.19.0 (PHP 8.5 CLI, opcache off) is recorded here for reference; commit a repeatable script before the release candidate.

  | Case                                       | Time per run |
  | ------------------------------------------ | ------------ |
  | Five-field schema, one nested level, valid | ~6 µs        |
  | Same schema, seven errors                  | ~32 µs       |
  | `anyOf()` of four, first operand matches   | ~0.6 µs      |
  | `anyOf()` of four, last operand matches    | ~7 µs        |
  | 200-row list of two-field schemas, valid   | ~0.4 ms      |
  | Same list, every row invalid (400 errors)  | ~1.8 ms      |

  Failures cost roughly five times a success because failures are signalled internally with exceptions, each of which JSON-encodes its errors on construction. That is not a blocker for 1.0, and it stays fixable afterwards only if 1.2 keeps the internal protocol out of the public contract.

## Phase 5 — Release mechanics

- **Package hygiene.** Add `.gitattributes` with `export-ignore` so Composer dist archives omit tests, docs, and the Node/Husky tooling.
- **Upgrade guide.** One document covering every breaking change from the last 0.x to 1.0, drawn from the changelog.
- **Docs refresh.** Final pass over `README.md`, `docs/`, and `llms.txt` against the frozen surface; remove the pre-1.0 notice and the "open decision" notes.
- **Release sequence.**

  | Release    | Content                                                                                           |
  | ---------- | ------------------------------------------------------------------------------------------------- |
  | 0.20       | Phase 1 decisions that change behavior (breaking), with migration notes                           |
  | 0.21       | Phase 2 features; Phase 3 `@internal`/`final` markers                                             |
  | 1.0.0-rc.1 | Feature and contract freeze; Phase 4 complete                                                     |
  | 1.0.0      | The release candidate, unchanged, after it has run in production consumers without a breaking fix |

  More 0.x releases are fine if a phase uncovers further problems; that is what 0.x is for.

## Post-1.0 (additive, against a frozen API)

None of these touch the public contract, so they are strictly better landed after v1.0.

### Schema composition & structure

- `forbidKeys(array $keys, ?string $message = null)` — explicit key deny-listing.
- `patternProperties()`, `propertyNames()` — key validation.
- `dependencies()` — cross-field dependencies.
- Tuple validation / `additionalItems()` for arrays.

### Ergonomics (considered)

- A public type-agnostic factory (today `MixedValidator` is internal and reachable only through the combinators) for fields that accept any value but still need `required()`, `default()`, or `transform()`.
- A custom message for the type check itself, e.g. `Validator::isInt('Must be a number')`; today only codes allow rewording `INVALID_TYPE`.
- A helper that groups errors by path for form rendering.
- `UuidVariant::V6` and `V8` cases.

### Quality (ongoing)

- Property-based tests for core validators (string patterns, numeric constraints).
- Performance benchmarking for hot paths (`validate`, `tryValidate`, schema validation), and an exception-free internal failure path if the baseline ever warrants it.

## Beyond core (likely separate packages)

Kept for context; intentionally out of the lightweight core scope. Adoption is a secondary concern, so only pursue the cheap, well-aligned ones.

- **Framework middleware** (e.g. a PSR-15 / Laravel / Symfony bridge) — the most reasonable of these and an adoption aid. Thin glue: wrap `validate()`, map `ValidationException` to a 422 response. Low effort, and worthwhile once the error contract (1.3) is frozen, since the point is machine-readable errors in the response.
- **Schema export to a standard format** (OpenAPI / JSON Schema) for frontend/backend sync — one-directional only. Depends on built-in constraints carrying machine-readable metadata, which the error model introduces; closures from `satisfies()`/`transform()` are not introspectable, so export covers only the declarative surface. (No `fromJson()` / round-trip: arbitrary closures cannot be reconstructed, and a lossy serializer that silently drops custom rules would be a footgun.)
- **Database-driven validation** (e.g. `lemmon/validator-doctrine`) — a `fromDatabaseTable()` generator that derives a validator from DB schema. Niche, heavy deps; far-future. (Rules that _query_ the DB need no core support — use `satisfies()`.)

## Not planned

- `filled()` — use `required()` + `notEmpty()` (optionally `nullifyEmpty()` or `pipe('trim')`).
- `optional()` / `nullable()` — redundant; fields are optional by default.
- `when()` — use external control flow, a schema-level `satisfies()`, or `conditional()` once it lands.
- Async validation — rules run synchronously; wrap remote checks in `satisfies()`.
- Specialized string / identifier / type-conversion helpers (trim/slugify/case, cuid2/nanoid/ulid, `toDateTime()`, JSON decode) — use `transform()`/`satisfies()` with external libraries.
- Validation analytics, A/B testing, result caching — out of scope for a focused validation core.

<?php

namespace App\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Base class for index-page filters.
 *
 * One subclass per resource (PatientFilter, AppointmentFilter, ...). Each declares:
 *   - sessionKey(): where the values are remembered between requests
 *   - rules():      the allowed fields and their validation
 *   - one method per field, named in camelCase, that narrows the query:
 *       protected function dateOfBirth(Builder $query, string $value): void
 *
 * Values live in the session, never in the URL (Post/Redirect/Get), so search
 * terms such as patient names or birth dates (PHI) stay out of addresses,
 * browser history and server logs.
 */
abstract class QueryFilter
{
    /** @var array<string, mixed> only filled, allowed values */
    protected array $values;

    final public function __construct(array $values = [])
    {
        $this->values = array_filter(
            Arr::only($values, array_keys(static::rules())),
            fn ($value) => $value !== null && $value !== '',
        );
    }

    /** Session key, e.g. "filters.patients". */
    abstract public static function sessionKey(): string;

    /** Validation rules; the keys are the only filters accepted. */
    abstract public static function rules(): array;

    /** Validate the submitted form and remember it for the index page. */
    public static function remember(Request $request): static
    {
        $values = $request->validate(static::rules());
        $request->session()->put(static::sessionKey(), $values);

        return new static($values);
    }

    /** The filters currently remembered for this resource. */
    public static function current(): static
    {
        return new static(session(static::sessionKey(), []));
    }

    public function apply(Builder $query): Builder
    {
        foreach ($this->values as $field => $value) {
            $this->{Str::camel($field)}($query, $value);
        }

        return $query;
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        return $this->values;
    }

    public function value(string $field): mixed
    {
        return $this->values[$field] ?? null;
    }

    /** True when at least one filter is set (enables "Clear filters", changes the empty state). */
    public function isActive(): bool
    {
        return $this->values !== [];
    }
}

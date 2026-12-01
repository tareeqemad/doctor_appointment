<?php

namespace App\Services\Pulse\Schema;

use BackedEnum;
use Illuminate\Validation\Rule;

/**
 * One argument of a Pulse tool, declared once: it gives both the Laravel validation rules the API
 * enforces and the JSON Schema Pulse's model is told about (GET /api/v1/agent/tools), so the two can
 * never drift apart.
 *
 *     Param::string('type')->required()->max(20)->describe('Visit type code from clinic_info.')
 *     Param::object('new_patient', [Param::string('first_name')->required(), ...])
 */
final class Param
{
    private bool $isRequired = false;

    private ?string $description = null;

    /** @var list<mixed> */
    private array $extraRules = [];

    /** @var array<string, mixed> */
    private array $schema;

    /** @param  list<Param>  $properties */
    private function __construct(public readonly string $name, private readonly string $type, private readonly array $properties = [])
    {
        $this->schema = ['type' => $type];
    }

    public static function string(string $name): self
    {
        return new self($name, 'string');
    }

    public static function integer(string $name): self
    {
        return new self($name, 'integer');
    }

    public static function boolean(string $name): self
    {
        return new self($name, 'boolean');
    }

    /** A calendar date, YYYY-MM-DD. */
    public static function date(string $name): self
    {
        return (new self($name, 'string'))->format('date', 'date_format:Y-m-d');
    }

    /** A moment with its offset, ISO 8601 (as find_slots returns it). */
    public static function dateTime(string $name): self
    {
        return (new self($name, 'string'))->format('date-time', 'date');
    }

    /** A public id (ULID) of something an earlier tool returned. */
    public static function id(string $name): self
    {
        return (new self($name, 'string'))->format(null, 'ulid');
    }

    /** A US phone number in any usual writing: (801) 555-0142, 801-555-0142, +18015550142. */
    public static function phone(string $name): self
    {
        $param = (new self($name, 'string'))->rule('regex:/^\+?1?[\s.-]*\(?\d{3}\)?[\s.-]*\d{3}[\s.-]*\d{4}$/');
        $param->schema['description'] = 'US phone number.';

        return $param;
    }

    /** @param  class-string<BackedEnum>|list<string>  $values */
    public static function oneOf(string $name, string|array $values): self
    {
        $param = new self($name, 'string');
        $param->schema['enum'] = is_string($values) ? array_map(fn (BackedEnum $case) => $case->value, $values::cases()) : $values;
        $param->extraRules[] = Rule::in($param->schema['enum']);

        return $param;
    }

    /** @param  list<Param>  $properties */
    public static function object(string $name, array $properties): self
    {
        return new self($name, 'object', $properties);
    }

    public function required(): self
    {
        $this->isRequired = true;

        return $this;
    }

    public function describe(string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function max(int $max): self
    {
        $this->schema[$this->type === 'integer' ? 'maximum' : 'maxLength'] = $max;
        $this->extraRules[] = "max:{$max}";

        return $this;
    }

    public function between(int $min, int $max): self
    {
        $this->schema += ['minimum' => $min, 'maximum' => $max];
        $this->extraRules[] = "between:{$min},{$max}";

        return $this;
    }

    /** Any other Laravel rule (no effect on the schema): 'email', 'before:today', … */
    public function rule(mixed $rule): self
    {
        $this->extraRules[] = $rule;

        return $this;
    }

    private function format(?string $schemaFormat, string $rule): self
    {
        if ($schemaFormat !== null) {
            $this->schema['format'] = $schemaFormat;
        }
        $this->extraRules[] = $rule;

        return $this;
    }

    /**
     * Laravel rules for this argument (and its properties, as "name.property").
     *
     * @return array<string, list<mixed>>
     */
    public function rules(string $prefix = '', bool $parentPresent = true): array
    {
        $key = $prefix.$this->name;
        $presence = match (true) {
            $this->isRequired && $prefix === '' => 'required',
            $this->isRequired => 'required_with:'.rtrim($prefix, '.'),
            default => 'nullable',
        };
        $type = ['string' => 'string', 'integer' => 'integer', 'boolean' => 'boolean', 'object' => 'array'][$this->type];

        $rules = [$key => [$presence, $type, ...$this->extraRules]];
        foreach ($this->properties as $property) {
            $rules += $property->rules($key.'.');
        }

        return $rules;
    }

    /** @return array<string, mixed> JSON Schema for this argument */
    public function jsonSchema(): array
    {
        $schema = array_filter(['description' => $this->description]) + $this->schema;

        if ($this->type === 'object') {
            $schema['properties'] = collect($this->properties)->mapWithKeys(fn (Param $p) => [$p->name => $p->jsonSchema()])->all();
            $schema['required'] = collect($this->properties)->filter->isRequired()->map->name->values()->all();
            $schema['additionalProperties'] = false;
        }

        return $schema;
    }

    public function isRequired(): bool
    {
        return $this->isRequired;
    }
}

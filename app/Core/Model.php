<?php
// app/Core/Model.php

declare(strict_types=1);

namespace App\Core;

/**
 * Model — Base
 *
 * Defines entity structure, holds data, and performs field-level validation.
 *
 * Forbidden:
 *   - No SQL
 *   - No DB calls
 *   - No HTML
 *   - No business logic
 *   - No API calls
 *
 * Pattern:
 *   Child models define $fillable and $rules, then call $this->validate($data).
 *   hydrate($data) populates the model from an associative array.
 *   toArray() returns the model's current data.
 */
abstract class Model
{
    /**
     * Columns that may be mass-assigned via hydrate().
     *
     * @var string[]
     */
    protected array $fillable = [];

    /**
     * Validation rules: ['field' => 'required|max:255|...']
     * Supported rules: required, max:{n}, min:{n}, numeric, email, in:{a,b,c}
     *
     * @var array<string,string>
     */
    protected array $rules = [];

    /**
     * Holds the validated/hydrated data after hydrate() is called.
     *
     * @var array<string,mixed>
     */
    protected array $attributes = [];

    /**
     * Field-level validation errors from the last validate() call.
     *
     * @var array<string,string>
     */
    protected array $errors = [];

    // ── Hydration ─────────────────────────────────────────────────────────────

    /**
     * Populate the model from an associative array.
     * Only keys present in $fillable are accepted.
     *
     * @param array<string,mixed> $data
     */
    public function hydrate(array $data): static
    {
        foreach ($this->fillable as $field) {
            if (array_key_exists($field, $data)) {
                $this->attributes[$field] = $data[$field];
            }
        }

        return $this;
    }

    /**
     * Return the model's current attributes.
     *
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        return $this->attributes;
    }

    /**
     * Get a single attribute value.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }

    /**
     * Set a single attribute value (must be in $fillable).
     */
    public function set(string $key, mixed $value): static
    {
        if (in_array($key, $this->fillable, true)) {
            $this->attributes[$key] = $value;
        }

        return $this;
    }

    // ── Validation ────────────────────────────────────────────────────────────

    /**
     * Validate the given data against $this->rules.
     *
     * @param  array<string,mixed> $data
     * @return bool  true = valid, false = has errors
     */
    public function validate(array $data): bool
    {
        $this->errors = [];

        foreach ($this->rules as $field => $ruleString) {
            $value = $data[$field] ?? null;
            $rules = explode('|', $ruleString);

            foreach ($rules as $rule) {
                $error = $this->applyRule($field, $value, $rule, $data);

                if ($error !== null) {
                    $this->errors[$field] = $error;
                    break; // first error per field
                }
            }
        }

        return empty($this->errors);
    }

    /**
     * Return validation errors from the last validate() call.
     *
     * @return array<string,string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * True if the last validate() call passed.
     */
    public function isValid(): bool
    {
        return empty($this->errors);
    }

    // ── Rule engine ───────────────────────────────────────────────────────────

    /**
     * Apply a single rule to a field value.
     * Returns an error string on failure, null on pass.
     *
     * @param  mixed  $value
     */
    private function applyRule(
        string $field,
        mixed  $value,
        string $rule,
        array  $data
    ): ?string {
        // Parameter rules: rule:param
        if (str_contains($rule, ':')) {
            [$ruleName, $param] = explode(':', $rule, 2);
        } else {
            $ruleName = $rule;
            $param    = '';
        }

        $label = ucfirst(str_replace('_', ' ', $field));

        return match ($ruleName) {
            'required' => ($value === null || $value === '')
                ? "{$label} is required."
                : null,

            'max' => (is_string($value) && mb_strlen($value) > (int) $param)
                ? "{$label} must not exceed {$param} characters."
                : null,

            'min' => (is_string($value) && mb_strlen((string) $value) < (int) $param)
                ? "{$label} must be at least {$param} characters."
                : null,

            'numeric' => ($value !== null && $value !== '' && !is_numeric($value))
                ? "{$label} must be a number."
                : null,

            'email' => ($value !== null && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL))
                ? "{$label} must be a valid email address."
                : null,

            'in' => ($value !== null && $value !== '' && !in_array((string) $value, explode(',', $param), true))
                ? "{$label} must be one of: {$param}."
                : null,

            'positive' => ($value !== null && $value !== '' && (float) $value <= 0)
                ? "{$label} must be greater than zero."
                : null,

            'date' => ($value !== null && $value !== '' && \DateTime::createFromFormat('Y-m-d', (string) $value) === false)
                ? "{$label} must be a valid date (YYYY-MM-DD)."
                : null,

            default => null, // unknown rules are silently ignored
        };
    }
}

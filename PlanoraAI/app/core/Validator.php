<?php
declare(strict_types=1);

/**
 * Small input validator.
 *
 *   $v = new Validator($data);
 *   $v->required('title')->max('title', 160)->in('priority', ['low','high']);
 *   if ($v->fails()) { $v->errors(); }
 */
final class Validator
{
    private array $errors = [];

    public function __construct(private array $data)
    {
    }

    public function value(string $field): mixed
    {
        $v = $this->data[$field] ?? null;
        return is_string($v) ? trim($v) : $v;
    }

    private function present(string $field): bool
    {
        $v = $this->value($field);
        return !($v === null || $v === '' || $v === []);
    }

    private function add(string $field, string $msg): void
    {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = $msg;
        }
    }

    public function required(string $field, string $label = ''): self
    {
        if (!$this->present($field)) {
            $this->add($field, ($label ?: ucfirst(str_replace('_', ' ', $field))) . ' is required.');
        }
        return $this;
    }

    public function email(string $field): self
    {
        if ($this->present($field) && !filter_var($this->value($field), FILTER_VALIDATE_EMAIL)) {
            $this->add($field, 'Enter a valid email address.');
        }
        return $this;
    }

    public function min(string $field, int $len, string $label = ''): self
    {
        if ($this->present($field) && mb_strlen((string) $this->value($field)) < $len) {
            $this->add($field, ($label ?: ucfirst($field)) . " must be at least $len characters.");
        }
        return $this;
    }

    public function max(string $field, int $len, string $label = ''): self
    {
        if ($this->present($field) && mb_strlen((string) $this->value($field)) > $len) {
            $this->add($field, ($label ?: ucfirst($field)) . " must be at most $len characters.");
        }
        return $this;
    }

    public function in(string $field, array $allowed): self
    {
        if ($this->present($field) && !in_array($this->value($field), $allowed, true)) {
            $this->add($field, 'Invalid value for ' . str_replace('_', ' ', $field) . '.');
        }
        return $this;
    }

    public function integer(string $field, int $min = PHP_INT_MIN, int $max = PHP_INT_MAX): self
    {
        if ($this->present($field)) {
            $v = filter_var($this->value($field), FILTER_VALIDATE_INT);
            if ($v === false || $v < $min || $v > $max) {
                $this->add($field, ucfirst(str_replace('_', ' ', $field)) . " must be a whole number between $min and $max.");
            }
        }
        return $this;
    }

    /** Accepts "Y-m-d H:i", "Y-m-d\TH:i" or "Y-m-d H:i:s". */
    public function datetime(string $field): self
    {
        if ($this->present($field) && self::parseDateTime((string) $this->value($field)) === null) {
            $this->add($field, 'Enter a valid date and time.');
        }
        return $this;
    }

    public function date(string $field): self
    {
        if ($this->present($field)) {
            $d = DateTime::createFromFormat('!Y-m-d', (string) $this->value($field));
            if (!$d || $d->format('Y-m-d') !== $this->value($field)) {
                $this->add($field, 'Enter a valid date.');
            }
        }
        return $this;
    }

    public function time(string $field): self
    {
        if ($this->present($field) && !preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', (string) $this->value($field))) {
            $this->add($field, 'Enter a valid time (HH:MM).');
        }
        return $this;
    }

    public function color(string $field): self
    {
        if ($this->present($field) && !preg_match('/^#[0-9a-fA-F]{6}$/', (string) $this->value($field))) {
            $this->add($field, 'Choose a valid colour.');
        }
        return $this;
    }

    /** $a must be strictly before $b (both datetimes). */
    public function before(string $a, string $b, string $msg): self
    {
        $x = self::parseDateTime((string) $this->value($a));
        $y = self::parseDateTime((string) $this->value($b));
        if ($x && $y && $x >= $y) {
            $this->add($b, $msg);
        }
        return $this;
    }

    public function custom(bool $ok, string $field, string $msg): self
    {
        if (!$ok) {
            $this->add($field, $msg);
        }
        return $this;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function errors(): array
    {
        return $this->errors;
    }

    /** Normalises to "Y-m-d H:i:s" or returns null. */
    public static function parseDateTime(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $value = str_replace('T', ' ', trim($value));
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d'] as $fmt) {
            $d = DateTime::createFromFormat('!' . $fmt, $value);
            $errors = DateTime::getLastErrors();
            if ($d && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $d->format('Y-m-d H:i:s');
            }
        }
        return null;
    }
}

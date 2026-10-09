<?php

declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;

/**
 * Validador de datos de entrada.
 *
 * Acepta las mismas reglas en texto que se usaban con Laravel
 * ('required|email|unique:users,email'), de modo que las validaciones de
 * los controladores migrados se copian tal cual y siguen produciendo el
 * mismo cuerpo de error 422.
 */
final class Validator
{
    /** @var array<string, list<string>> */
    private array $errors = [];

    /** @var array<string, mixed> */
    private array $validated = [];

    /**
     * Reglas del campo que se esta validando.
     *
     * min/max necesitan saberlo: por HTTP todo llega como cadena, asi que
     * el tipo de PHP no basta para decidir si "200" es un numero que debe
     * compararse por valor o un texto que debe medirse por longitud. Se
     * decide por las reglas declaradas, igual que hace Laravel.
     *
     * @var list<string>
     */
    private array $currentRules = [];

    /**
     * @param array<string, mixed> $data
     * @param array<string, string|list<string>> $rules
     * @param array<string, string> $messages mensajes a medida por "campo.regla"
     */
    private function __construct(
        private readonly array $data,
        private readonly array $rules,
        private readonly array $messages = []
    ) {
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string|list<string>> $rules
     * @param array<string, string> $messages
     */
    public static function make(array $data, array $rules, array $messages = []): self
    {
        $validator = new self($data, $rules, $messages);
        $validator->run();

        return $validator;
    }

    private function run(): void
    {
        foreach ($this->rules as $field => $ruleSet) {
            $rules = is_array($ruleSet) ? $ruleSet : explode('|', $ruleSet);
            $rules = array_map('trim', array_filter($rules, static fn ($r) => $r !== ''));

            $present = array_key_exists($field, $this->data);
            $value = $this->data[$field] ?? null;

            // 'sometimes': si el campo no viene, no se valida nada mas.
            if (in_array('sometimes', $rules, true) && !$present) {
                continue;
            }

            $nullable = in_array('nullable', $rules, true);
            $obligatorio = in_array('required', $rules, true) || $this->requiredIfAplica($rules);
            $isEmpty = $value === null || $value === '' || (is_array($value) && $value === []);

            if ($isEmpty) {
                if ($obligatorio) {
                    $this->addError($field, 'required', 'El campo :campo es obligatorio.');

                    continue;
                }

                // Vacio y no obligatorio: se conserva el null y no se aplican
                // las reglas de formato (igual que Laravel con nullable).
                if ($nullable || !$present) {
                    if ($present) {
                        $this->validated[$field] = $value === '' ? null : $value;
                    }

                    continue;
                }
            }

            $failed = false;
            $this->currentRules = array_values($rules);

            foreach ($rules as $rule) {
                // required_if ya se resolvio arriba, al decidir si el campo
                // vacio era obligatorio; aqui no tiene nada que comprobar.
                if (in_array($rule, ['required', 'nullable', 'sometimes'], true)
                    || str_starts_with(strtolower($rule), 'required_if:')
                ) {
                    continue;
                }

                if (!$this->applyRule($field, $value, $rule)) {
                    $failed = true;
                }
            }

            if (!$failed) {
                $this->validated[$field] = $value;
            }
        }
    }

    /**
     * Resuelve 'required_if:otro_campo,valor[,valor...]': el campo es
     * obligatorio solo cuando otro campo de la misma peticion vale alguno
     * de los valores indicados. Es lo que usan, por ejemplo, las
     * donaciones en especie, donde la descripcion y el valor estimado solo
     * se exigen si el tipo es 'especie' o 'servicio'.
     *
     * @param list<string> $rules
     */
    private function requiredIfAplica(array $rules): bool
    {
        foreach ($rules as $rule) {
            if (!str_starts_with(strtolower($rule), 'required_if:')) {
                continue;
            }

            $params = array_map('trim', explode(',', substr($rule, 12)));
            $otroCampo = array_shift($params);

            if ($otroCampo === null || $otroCampo === '' || $params === []) {
                continue;
            }

            $otroValor = $this->data[$otroCampo] ?? null;

            if (is_scalar($otroValor) && in_array((string) $otroValor, $params, true)) {
                return true;
            }
        }

        return false;
    }

    private function applyRule(string $field, mixed $value, string $rule): bool
    {
        [$name, $parameter] = array_pad(explode(':', $rule, 2), 2, null);
        $name = strtolower((string) $name);
        $params = $parameter === null ? [] : array_map('trim', explode(',', $parameter));

        return match ($name) {
            'string' => $this->check($field, is_string($value), 'string', 'El campo :campo debe ser texto.'),
            'integer', 'int' => $this->check(
                $field,
                is_int($value) || (is_string($value) && preg_match('/^-?\d+$/', $value) === 1),
                'integer',
                'El campo :campo debe ser un numero entero.'
            ),
            'numeric' => $this->check($field, is_numeric($value), 'numeric', 'El campo :campo debe ser numerico.'),
            'boolean', 'bool' => $this->check(
                $field,
                in_array($value, [true, false, 0, 1, '0', '1', 'true', 'false'], true),
                'boolean',
                'El campo :campo debe ser verdadero o falso.'
            ),
            'array' => $this->check($field, is_array($value), 'array', 'El campo :campo debe ser una lista.'),
            'email' => $this->check(
                $field,
                is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
                'email',
                'El campo :campo debe ser un correo valido.'
            ),
            'url' => $this->check(
                $field,
                is_string($value) && filter_var($value, FILTER_VALIDATE_URL) !== false,
                'url',
                'El campo :campo debe ser una URL valida.'
            ),
            'date' => $this->check($field, $this->isDate($value), 'date', 'El campo :campo debe ser una fecha valida.'),
            'min' => $this->checkMin($field, $value, (float) ($params[0] ?? 0)),
            'max' => $this->checkMax($field, $value, (float) ($params[0] ?? 0)),
            'digits' => $this->check(
                $field,
                is_scalar($value) && preg_match('/^\d{' . (int) ($params[0] ?? 0) . '}$/', (string) $value) === 1,
                'digits',
                'El campo :campo debe tener ' . (int) ($params[0] ?? 0) . ' digitos.'
            ),
            'in' => $this->check(
                $field,
                is_scalar($value) && in_array((string) $value, $params, true),
                'in',
                'El valor de :campo no es valido.'
            ),
            'not_in' => $this->check(
                $field,
                is_scalar($value) && !in_array((string) $value, $params, true),
                'not_in',
                'El valor de :campo no es valido.'
            ),
            'confirmed' => $this->check(
                $field,
                ($this->data[$field . '_confirmation'] ?? null) === $value,
                'confirmed',
                'La confirmacion de :campo no coincide.'
            ),
            'same' => $this->check(
                $field,
                ($this->data[$params[0] ?? ''] ?? null) === $value,
                'same',
                'El campo :campo debe coincidir con ' . ($params[0] ?? '') . '.'
            ),
            'different' => $this->check(
                $field,
                ($this->data[$params[0] ?? ''] ?? null) !== $value,
                'different',
                'El campo :campo debe ser distinto de ' . ($params[0] ?? '') . '.'
            ),
            'regex' => $this->check(
                $field,
                is_scalar($value) && @preg_match($params[0] ?? '//', (string) $value) === 1,
                'regex',
                'El formato de :campo no es valido.'
            ),
            'after' => $this->checkDateComparison($field, $value, $params[0] ?? 'now', 'after'),
            'before' => $this->checkDateComparison($field, $value, $params[0] ?? 'now', 'before'),
            'unique' => $this->checkUnique($field, $value, $params),
            'exists' => $this->checkExists($field, $value, $params),
            default => throw new InvalidArgumentException("Regla de validacion desconocida: {$name}"),
        };
    }

    private function isDate(mixed $value): bool
    {
        if (!is_string($value) || trim($value) === '') {
            return false;
        }

        return Dates::parse($value) !== null;
    }

    /**
     * Decide como interpretar min/max: por valor numerico, por numero de
     * elementos o por longitud de texto.
     */
    private function sizeMode(mixed $value): string
    {
        if (is_array($value)) {
            return 'array';
        }

        // Si el campo se declaro numerico, "200" se compara como 200 y no
        // como un texto de 3 caracteres.
        foreach ($this->currentRules as $rule) {
            if (in_array(strtolower($rule), ['numeric', 'integer', 'int'], true)) {
                return 'numeric';
            }
        }

        return (is_int($value) || is_float($value)) ? 'numeric' : 'string';
    }

    private function checkMin(string $field, mixed $value, float $min): bool
    {
        switch ($this->sizeMode($value)) {
            case 'numeric':
                return $this->check(
                    $field,
                    is_numeric($value) && (float) $value >= $min,
                    'min',
                    "El campo :campo debe ser al menos {$min}."
                );

            case 'array':
                return $this->check(
                    $field,
                    count((array) $value) >= $min,
                    'min',
                    'El campo :campo debe tener al menos ' . (int) $min . ' elementos.'
                );

            default:
                return $this->check(
                    $field,
                    mb_strlen((string) $value) >= $min,
                    'min',
                    'El campo :campo debe tener al menos ' . (int) $min . ' caracteres.'
                );
        }
    }

    private function checkMax(string $field, mixed $value, float $max): bool
    {
        switch ($this->sizeMode($value)) {
            case 'numeric':
                return $this->check(
                    $field,
                    is_numeric($value) && (float) $value <= $max,
                    'max',
                    "El campo :campo no puede ser mayor que {$max}."
                );

            case 'array':
                return $this->check(
                    $field,
                    count((array) $value) <= $max,
                    'max',
                    'El campo :campo no puede tener mas de ' . (int) $max . ' elementos.'
                );

            default:
                return $this->check(
                    $field,
                    mb_strlen((string) $value) <= $max,
                    'max',
                    'El campo :campo no puede tener mas de ' . (int) $max . ' caracteres.'
                );
        }
    }

    private function checkDateComparison(string $field, mixed $value, string $other, string $rule): bool
    {
        $date = is_string($value) ? Dates::parse($value) : null;
        $compare = Dates::parse($this->data[$other] ?? $other);

        if ($date === null || $compare === null) {
            return $this->check($field, false, $rule, 'El campo :campo debe ser una fecha valida.');
        }

        $valid = $rule === 'after' ? $date > $compare : $date < $compare;
        $texto = $rule === 'after' ? 'posterior' : 'anterior';

        return $this->check($field, $valid, $rule, "El campo :campo debe ser una fecha {$texto} a {$other}.");
    }

    /**
     * unique:tabla,columna[,id_a_ignorar]
     *
     * @param list<string> $params
     */
    private function checkUnique(string $field, mixed $value, array $params): bool
    {
        $table = $params[0] ?? '';
        $column = $params[1] ?? $field;
        $ignoreId = $params[2] ?? null;

        if ($table === '') {
            throw new InvalidArgumentException("La regla unique de '{$field}' requiere una tabla.");
        }

        $query = (new QueryBuilder($table))->where($column, '=', $value);

        if ($ignoreId !== null && $ignoreId !== '') {
            $query->where('id', '!=', $ignoreId);
        }

        // Una fila borrada logicamente no debe bloquear el valor: si un
        // votante fue eliminado, su cedula tiene que poder reutilizarse.
        if ($this->tableHasColumn($table, 'deleted_at')) {
            $query->whereNull('deleted_at');
        }

        return $this->check($field, !$query->exists(), 'unique', 'El valor de :campo ya esta registrado.');
    }

    /**
     * exists:tabla,columna
     *
     * @param list<string> $params
     */
    private function checkExists(string $field, mixed $value, array $params): bool
    {
        $table = $params[0] ?? '';
        $column = $params[1] ?? 'id';

        if ($table === '') {
            throw new InvalidArgumentException("La regla exists de '{$field}' requiere una tabla.");
        }

        $query = (new QueryBuilder($table))->where($column, '=', $value);

        if ($this->tableHasColumn($table, 'deleted_at')) {
            $query->whereNull('deleted_at');
        }

        return $this->check($field, $query->exists(), 'exists', 'El valor de :campo no existe.');
    }

    private function tableHasColumn(string $table, string $column): bool
    {
        static $cache = [];
        $key = $table . '.' . $column;

        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        $rows = Database::connection()->select(
            'SELECT 1 FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1',
            [$table, $column]
        );

        return $cache[$key] = $rows !== [];
    }

    private function check(string $field, bool $passes, string $rule, string $message): bool
    {
        if (!$passes) {
            $this->addError($field, $rule, $message);
        }

        return $passes;
    }

    private function addError(string $field, string $rule, string $defaultMessage): void
    {
        $message = $this->messages[$field . '.' . $rule]
            ?? $this->messages[$field]
            ?? str_replace(':campo', $this->label($field), $defaultMessage);

        $this->errors[$field][] = $message;
    }

    private function label(string $field): string
    {
        return str_replace('_', ' ', $field);
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function passes(): bool
    {
        return $this->errors === [];
    }

    /** @return array<string, list<string>> */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * @return array<string, mixed>
     * @throws ValidationException
     */
    public function validate(): array
    {
        if ($this->fails()) {
            throw new ValidationException($this->errors);
        }

        return $this->validated;
    }

    /** @return array<string, mixed> */
    public function validated(): array
    {
        return $this->validated;
    }
}

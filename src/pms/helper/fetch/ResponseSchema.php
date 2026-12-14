<?php

declare(strict_types=1);

namespace pms\helper\fetch;

use InvalidArgumentException;
use stdClass;

/** 响应分支用到的 JSON Schema 关键字。未知规则在发送前报错，避免误命中。 */
final class ResponseSchema
{
    private const TYPES = ['object', 'array', 'string', 'integer', 'number', 'boolean', 'null'];

    /** 检查声明，属性和数组元素按相同规则递归校验。 */
    public static function validate(mixed $schema, string $path): void
    {
        if (!is_array($schema) || ($schema !== [] && array_is_list($schema))) {
            throw new InvalidArgumentException("{$path} 须为对象");
        }
        foreach ($schema as $key => $value) {
            $at = "{$path}.{$key}";
            $valid = match ($key) {
                'type' => in_array($value, self::TYPES, true),
                'const' => true,
                'enum' => is_array($value) && array_is_list($value) && $value !== [],
                'required' => is_array($value) && array_is_list($value)
                    && count(array_filter($value, 'is_string')) === count($value),
                'properties' => is_array($value) && ($value === [] || !array_is_list($value)),
                'items' => is_array($value),
                'additionalProperties' => is_bool($value),
                'minLength', 'maxLength', 'minItems', 'maxItems' => is_int($value) && $value >= 0,
                'minimum', 'maximum' => is_int($value) || is_float($value),
                default => throw new InvalidArgumentException("{$at} 不支持此校验关键字"),
            };
            if (!$valid) {
                throw new InvalidArgumentException("{$at} 声明无效");
            }
            if ($key === 'properties') {
                foreach ($value as $field => $rule) {
                    self::validate($rule, "{$at}.{$field}");
                }
            } elseif ($key === 'items') {
                self::validate($value, $at);
            }
        }
    }

    /** 在 JSON 中保持空 schema 与 properties 的对象形态。 */
    public static function toObject(array $schema): stdClass
    {
        if (isset($schema['properties'])) {
            $schema['properties'] = (object)array_map(self::toObject(...), $schema['properties']);
        }
        if (isset($schema['items'])) {
            $schema['items'] = self::toObject($schema['items']);
        }
        return (object)$schema;
    }

    /** 使用 JSON 解码后的原生类型，区分对象、数组、布尔值和数字。 */
    public static function matches(array $schema, mixed $value): bool
    {
        if (isset($schema['type']) && !self::hasType($value, $schema['type'])) {
            return false;
        }
        if (array_key_exists('const', $schema) && !self::equal($value, $schema['const'])) {
            return false;
        }
        if (isset($schema['enum']) && !array_filter($schema['enum'], static fn($v) => self::equal($value, $v))) {
            return false;
        }
        if ($value instanceof stdClass) {
            $fields = (array)$value;
            $properties = $schema['properties'] ?? [];
            if (array_diff_key(array_flip($schema['required'] ?? []), $fields)) {
                return false;
            }
            if (($schema['additionalProperties'] ?? true) === false && array_diff_key($fields, $properties)) {
                return false;
            }
            foreach (array_intersect_key($properties, $fields) as $name => $rule) {
                if (!self::matches($rule, $fields[$name])) {
                    return false;
                }
            }
        } elseif (is_array($value)) {
            if (count($value) < ($schema['minItems'] ?? 0) || count($value) > ($schema['maxItems'] ?? PHP_INT_MAX)) {
                return false;
            }
            if (isset($schema['items'])) {
                foreach ($value as $item) {
                    if (!self::matches($schema['items'], $item)) {
                        return false;
                    }
                }
            }
        } elseif (is_string($value) && (isset($schema['minLength']) || isset($schema['maxLength']))) {
            $length = preg_match_all('/./us', $value);
            return $length !== false && $length >= ($schema['minLength'] ?? 0) && $length <= ($schema['maxLength'] ?? PHP_INT_MAX);
        } elseif (is_int($value) || is_float($value)) {
            return $value >= ($schema['minimum'] ?? -INF) && $value <= ($schema['maximum'] ?? INF);
        }
        return true;
    }

    private static function hasType(mixed $value, string $type): bool
    {
        return match ($type) {
            'object' => $value instanceof stdClass,
            'array' => is_array($value),
            'string' => is_string($value),
            'integer' => is_int($value) || (is_float($value) && floor($value) === $value),
            'number' => is_int($value) || is_float($value),
            'boolean' => is_bool($value),
            'null' => $value === null,
        };
    }

    private static function equal(mixed $actual, mixed $expected): bool
    {
        if (is_numeric($actual) && is_numeric($expected) && !is_string($actual) && !is_string($expected)) {
            return $actual == $expected;
        }
        if (!is_array($expected) && !$expected instanceof stdClass) {
            return $actual === $expected;
        }
        if ($expected instanceof stdClass || !array_is_list($expected)) {
            if (!$actual instanceof stdClass) {
                return false;
            }
            $expected = (array)$expected;
            $actual = (array)$actual;
        }
        if (!is_array($actual) || count($actual) !== count($expected)) {
            return false;
        }
        foreach ($expected as $key => $value) {
            if (!array_key_exists($key, $actual) || !self::equal($actual[$key], $value)) {
                return false;
            }
        }
        return true;
    }
}

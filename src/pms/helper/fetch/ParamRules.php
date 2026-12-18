<?php

declare(strict_types=1);

namespace pms\helper\fetch;

use InvalidArgumentException;
use stdClass;

/**
 * 字段规则：字段名 => 规则，写法对齐 server 的 $validate，只保留 JSON 能表达的静态规则。
 * 请求信封模板的 params、Http2MCP 的 input、工作流的节点与运行上下文声明共用。
 * 字段契约见 APM《请求信封模板格式》。
 */
final class ParamRules
{
    public const TYPES = ['string', 'int', 'float', 'boolean', 'array', 'enum', 'package', 'packages', 'data_url', 'http_url'];

    /** 标量类型：可以写入 query、请求头、url 路径等字符串位置。 */
    public const SCALAR_TYPES = ['string', 'int', 'float', 'boolean', 'enum', 'data_url', 'http_url'];

    private const KEYS = ['desc', 'required', 'empty-text', 'default', 'type', 'enum', 'package', 'item', 'min', 'max', 'minlength', 'maxlength'];

    private const TEXT_TYPES = ['string', 'data_url', 'http_url'];

    private const FIELD_NAME = '/^[A-Za-z_][A-Za-z0-9_]*$/D';

    /** @param array<string, array> $fields 字段名 => 规范化规则，package 已编译为 self */
    private function __construct(private readonly array $fields)
    {
    }

    /**
     * 解析字段规则，声明错误时抛出异常，信息含字段位置。
     *
     * @param mixed $rules 字段名 => 规则
     * @param string $path 出错时报告的位置
     */
    public static function fromArray(mixed $rules, string $path = 'params'): self
    {
        if ($rules instanceof stdClass) {
            $rules = (array)$rules;
        }
        if (!is_array($rules) || ($rules !== [] && array_is_list($rules))) {
            throw new InvalidArgumentException("{$path} 须为「字段名 => 规则」对象");
        }
        $fields = [];
        foreach ($rules as $name => $rule) {
            $name = (string)$name;
            if (!preg_match(self::FIELD_NAME, $name)) {
                throw new InvalidArgumentException("{$path} 的字段名 {$name} 无效");
            }
            $fields[$name] = self::rule($rule, "{$path}.{$name}", true);
        }
        return new self($fields);
    }

    /** 导出规范化的规则声明，可再次由 fromArray 解析。 */
    public function toArray(): array
    {
        return array_map(self::export(...), $this->fields);
    }

    /** @return list<string> 字段名 */
    public function names(): array
    {
        return array_keys($this->fields);
    }

    public function has(string $name): bool
    {
        return isset($this->fields[$name]);
    }

    /** 字段是否必填。 */
    public function required(string $name): bool
    {
        return $this->field($name)['required'];
    }

    /** 两个字段的类型声明是否一致：比较类型、枚举值、元素规则与下级字段，忽略说明、默认值和范围。 */
    public static function sameType(self $left, string $leftName, self $right, string $rightName): bool
    {
        return self::signature($left->field($leftName)) === self::signature($right->field($rightName));
    }

    /**
     * 按声明校验并规范化参数：取值、默认值、必填、类型、范围。
     * 未声明的字段丢弃，没有值的选填字段不出现；null 按未提交处理。
     *
     * @param array|stdClass $values 参数
     * @param string $path 出错时报告的位置
     * @return array 规范化后的参数，JSON 对象保持原有形态
     */
    public function apply(array|stdClass $values, string $path = 'params'): array
    {
        $values = (array)$values;
        $result = [];
        foreach ($this->fields as $name => $rule) {
            $value = self::value($rule, $values[$name] ?? null, "{$path}.{$name}");
            if ($value !== null) {
                $result[$name] = $value;
            }
        }
        return $result;
    }

    /**
     * 只检查已提交的字段，用于分批到达的数据；缺失的必填字段由 missing 判断。
     *
     * @return array 规范化后的已提交字段
     */
    public function applyPresent(array $values, string $path = 'params'): array
    {
        $result = [];
        foreach (array_intersect_key($values, $this->fields) as $name => $value) {
            if ($value !== null) {
                $result[$name] = self::value($this->fields[$name], $value, "{$path}.{$name}");
            }
        }
        return $result;
    }

    /** @return list<string> 缺失且没有默认值的必填字段 */
    public function missing(array $values): array
    {
        $missing = [];
        foreach ($this->fields as $name => $rule) {
            if ($rule['required'] && !isset($rule['default']) && ($values[$name] ?? null) === null) {
                $missing[] = $name;
            }
        }
        return $missing;
    }

    /**
     * 沿点路径查找规则，供占位符、引用路径做静态检查。
     *
     * @param list<string> $segments 路径段，首段为字段名
     * @return array{type: ?string, required: bool, open: bool} type 为路径终点类型，未声明类型时为 null；
     *         required 表示沿途每一级都必有值；open 表示路径进入了未声明结构的部分
     * @throws InvalidArgumentException 路径不存在
     */
    public function locate(array $segments, string $label): array
    {
        $name = array_shift($segments);
        if (!isset($this->fields[$name])) {
            throw new InvalidArgumentException("{$label} 引用的字段 {$name} 未声明");
        }
        $rule = $this->fields[$name];
        $required = $rule['required'] || isset($rule['default']);
        while ($segments !== []) {
            $segment = array_shift($segments);
            $type = $rule['type'] ?? null;
            if ($type === null || ($type === 'array' && !isset($rule['item']))) {
                return ['type' => null, 'required' => false, 'open' => true];
            }
            if ($type === 'package') {
                if (!$rule['package']->has($segment)) {
                    throw new InvalidArgumentException("{$label} 引用的字段 {$segment} 未声明");
                }
                $rule = $rule['package']->field($segment);
                $required = $required && ($rule['required'] || isset($rule['default']));
                continue;
            }
            if (($type === 'packages' || $type === 'array') && preg_match('/^(0|[1-9]\d*)$/D', $segment)) {
                $required = false;
                if ($type === 'array') {
                    $rule = $rule['item'];
                    continue;
                }
                if ($segments === []) {
                    return ['type' => 'package', 'required' => false, 'open' => false];
                }
                $field = array_shift($segments);
                if (!$rule['package']->has($field)) {
                    throw new InvalidArgumentException("{$label} 引用的字段 {$field} 未声明");
                }
                $rule = $rule['package']->field($field);
                continue;
            }
            throw new InvalidArgumentException("{$label} 的路径段 {$segment} 无法进入 {$type} 类型");
        }
        return ['type' => $rule['type'] ?? null, 'required' => $required, 'open' => false];
    }

    /** 转换为标准 JSON Schema，供 MCP 工具清单使用。 */
    public function toJsonSchema(): array
    {
        $properties = [];
        $required = [];
        foreach ($this->fields as $name => $rule) {
            $properties[$name] = self::schema($rule);
            if ($rule['required']) {
                $required[] = $name;
            }
        }
        $schema = ['type' => 'object', 'properties' => (object)$properties];
        if ($required !== []) {
            $schema['required'] = $required;
        }
        $schema['additionalProperties'] = false;
        return $schema;
    }

    private function field(string $name): array
    {
        return $this->fields[$name] ?? throw new InvalidArgumentException("字段 {$name} 未声明");
    }

    /** 解析单条规则；$field 为 false 时是数组元素规则，不接受 required、default。 */
    private static function rule(mixed $rule, string $path, bool $field): array
    {
        if ($rule instanceof stdClass) {
            $rule = (array)$rule;
        }
        if (!is_array($rule) || ($rule !== [] && array_is_list($rule))) {
            throw new InvalidArgumentException("{$path} 须为规则对象");
        }
        $unknown = array_diff(array_keys($rule), $field ? self::KEYS : array_diff(self::KEYS, ['required', 'default']));
        if ($unknown !== []) {
            throw new InvalidArgumentException("{$path} 包含未定义的规则：" . implode('、', $unknown));
        }
        $type = $rule['type'] ?? null;
        if ($type !== null && !in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("{$path}.type 须为 " . implode('、', self::TYPES));
        }
        // 数组元素规则作用于每个已存在的元素，按必有值处理。
        $result = ['required' => $field ? ($rule['required'] ?? false) : true];
        if (!is_bool($result['required'])) {
            throw new InvalidArgumentException("{$path}.required 须为布尔值");
        }
        if (isset($rule['desc'])) {
            if (!is_string($rule['desc'])) {
                throw new InvalidArgumentException("{$path}.desc 须为字符串");
            }
            $result['desc'] = $rule['desc'];
        }
        if ($type !== null) {
            $result['type'] = $type;
        }
        $allowed = match ($type) {
            'enum' => ['enum'],
            'package', 'packages' => ['package'],
            'array' => ['item'],
            'int', 'float' => ['min', 'max'],
            'string', 'data_url', 'http_url' => ['minlength', 'maxlength', 'empty-text'],
            default => [],
        };
        $misplaced = array_diff(array_intersect(array_keys($rule), ['enum', 'package', 'item', 'min', 'max', 'minlength', 'maxlength', 'empty-text']), $allowed);
        if ($misplaced !== []) {
            throw new InvalidArgumentException("{$path} 的 " . implode('、', $misplaced) . ' 不适用于类型 ' . ($type ?? '未声明'));
        }
        if ($type === 'enum') {
            $enum = $rule['enum'] ?? null;
            if (!is_array($enum) || $enum === [] || !array_is_list($enum)
                || array_filter($enum, static fn($item) => !is_scalar($item)) !== []) {
                throw new InvalidArgumentException("{$path}.enum 须为非空的标量列表");
            }
            $result['enum'] = $enum;
        }
        if ($type === 'package' || $type === 'packages') {
            if (!isset($rule['package'])) {
                throw new InvalidArgumentException("{$path}.package 须声明下级字段规则");
            }
            $result['package'] = self::fromArray($rule['package'], "{$path}.package");
        }
        if (isset($rule['item'])) {
            $result['item'] = self::rule($rule['item'], "{$path}.item", false);
        }
        foreach (['min', 'max'] as $key) {
            if (array_key_exists($key, $rule)) {
                if (!is_int($rule[$key]) && !is_float($rule[$key])) {
                    throw new InvalidArgumentException("{$path}.{$key} 须为数值");
                }
                $result[$key] = $rule[$key];
            }
        }
        foreach (['minlength', 'maxlength'] as $key) {
            if (array_key_exists($key, $rule)) {
                if (!is_int($rule[$key]) || $rule[$key] < 0) {
                    throw new InvalidArgumentException("{$path}.{$key} 须为非负整数");
                }
                $result[$key] = $rule[$key];
            }
        }
        if (array_key_exists('empty-text', $rule)) {
            if (!is_bool($rule['empty-text'])) {
                throw new InvalidArgumentException("{$path}.empty-text 须为布尔值");
            }
            $result['empty-text'] = $rule['empty-text'];
        }
        if (array_key_exists('default', $rule)) {
            if ($rule['default'] === null) {
                throw new InvalidArgumentException("{$path}.default 不能为 null");
            }
            $result['default'] = self::value($result + ['required' => false], $rule['default'], "{$path}.default");
        }
        return $result;
    }

    /** 按单条规则处理值，返回 null 表示没有值。 */
    private static function value(array $rule, mixed $value, string $path): mixed
    {
        $value ??= $rule['default'] ?? null;
        if ($value === null) {
            if ($rule['required']) {
                throw new InvalidArgumentException("{$path} 不能为空");
            }
            return null;
        }
        if ($rule['required'] && $value === '' && !($rule['empty-text'] ?? false)) {
            throw new InvalidArgumentException("{$path} 不能为空字符串");
        }
        $type = $rule['type'] ?? null;
        $valid = match ($type) {
            null => true,
            'string' => is_string($value),
            'int' => is_int($value),
            'float' => is_int($value) || is_float($value),
            'boolean' => is_bool($value),
            'enum' => in_array($value, $rule['enum'], true),
            'data_url' => is_string($value)
                && preg_match('#^data:[^,;]*(;[^,;=]+=[^,;]*)*;base64,(.*)$#s', $value, $matches) === 1
                && base64_decode($matches[2], true) !== false,
            'http_url' => is_string($value)
                && preg_match('~^https?://[^/\s?#]+~i', $value) === 1
                && filter_var($value, FILTER_VALIDATE_URL) !== false,
            'array' => is_array($value) || $value instanceof stdClass,
            'package' => $value instanceof stdClass || (is_array($value) && ($value === [] || !array_is_list($value))),
            'packages' => is_array($value) && array_is_list($value),
        };
        if (!$valid) {
            throw new InvalidArgumentException("{$path} 须为 " . ($type === 'enum' ? implode('、', array_map('json_encode', $rule['enum'])) : $type));
        }
        if (($type === 'int' || $type === 'float')
            && ($value < ($rule['min'] ?? -INF) || $value > ($rule['max'] ?? INF))) {
            throw new InvalidArgumentException("{$path} 超出范围");
        }
        if (in_array($type, self::TEXT_TYPES, true)) {
            $length = mb_strlen($value);
            if ($length < ($rule['minlength'] ?? 0) || $length > ($rule['maxlength'] ?? PHP_INT_MAX)) {
                throw new InvalidArgumentException("{$path} 长度超出范围");
            }
        }
        if ($type === 'package') {
            $fields = $rule['package']->apply($value, $path);
            return $value instanceof stdClass ? (object)$fields : $fields;
        }
        if ($type === 'packages') {
            $items = [];
            foreach ($value as $index => $item) {
                if (!$item instanceof stdClass && !(is_array($item) && ($item === [] || !array_is_list($item)))) {
                    throw new InvalidArgumentException("{$path}.{$index} 须为对象");
                }
                $fields = $rule['package']->apply($item, "{$path}.{$index}");
                $items[] = $item instanceof stdClass ? (object)$fields : $fields;
            }
            return $items;
        }
        if ($type === 'array' && isset($rule['item'])) {
            if (!is_array($value) || !array_is_list($value)) {
                throw new InvalidArgumentException("{$path} 须为列表");
            }
            $items = [];
            foreach ($value as $index => $item) {
                $items[] = self::value($rule['item'], $item, "{$path}.{$index}");
            }
            return $items;
        }
        return $value;
    }

    private static function export(array $rule): array
    {
        if (isset($rule['package'])) {
            $rule['package'] = (object)$rule['package']->toArray();
        }
        if (isset($rule['item'])) {
            $rule['item'] = self::export($rule['item']);
            unset($rule['item']['required']);
        }
        if (!$rule['required']) {
            unset($rule['required']);
        }
        return $rule;
    }

    private static function signature(array $rule): string
    {
        $parts = [$rule['type'] ?? '*'];
        if (isset($rule['enum'])) {
            $parts[] = json_encode($rule['enum']);
        }
        if (isset($rule['item'])) {
            $parts[] = '[' . self::signature($rule['item']) . ']';
        }
        if (isset($rule['package'])) {
            $fields = [];
            foreach ($rule['package']->fields as $name => $field) {
                $fields[] = $name . ($field['required'] ? '' : '?') . ':' . self::signature($field);
            }
            $parts[] = '{' . implode(',', $fields) . '}';
        }
        return implode('', $parts);
    }

    private static function schema(array $rule): array
    {
        $schema = match ($rule['type'] ?? null) {
            null => [],
            'string', 'data_url', 'http_url' => ['type' => 'string'],
            'int' => ['type' => 'integer'],
            'float' => ['type' => 'number'],
            'boolean' => ['type' => 'boolean'],
            'enum' => ['enum' => $rule['enum']],
            'array' => isset($rule['item']) ? ['type' => 'array', 'items' => self::schema($rule['item'])] : ['type' => ['object', 'array']],
            'package' => self::objectSchema($rule['package']),
            'packages' => ['type' => 'array', 'items' => self::objectSchema($rule['package'])],
        };
        if (isset($rule['desc']) && $rule['desc'] !== '') {
            $schema['description'] = $rule['desc'];
        }
        if (array_key_exists('default', $rule)) {
            $schema['default'] = $rule['default'];
        }
        foreach (['min' => 'minimum', 'max' => 'maximum', 'minlength' => 'minLength', 'maxlength' => 'maxLength'] as $key => $keyword) {
            if (isset($rule[$key])) {
                $schema[$keyword] = $rule[$key];
            }
        }
        return $schema;
    }

    private static function objectSchema(self $rules): array
    {
        $schema = $rules->toJsonSchema();
        unset($schema['additionalProperties']);
        return $schema;
    }
}

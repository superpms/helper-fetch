<?php

declare(strict_types=1);

namespace pms\helper\fetch;

use InvalidArgumentException;
use stdClass;

/**
 * 请求信封模板：request 中以 {根.路径} 写占位符，绑定后得到请求信封。
 * 独立模板以 params 声明参数根；嵌入 Http2MCP、工作流的模板不写 params，参数根由所在协议声明。
 * 字段契约见 APM《请求信封模板格式》。
 */
final class EnvelopeTemplate
{
    /** url 路径段：替换后做 URL 编码。 */
    public const POSITION_URL = 'url';

    /** JSON 请求体：替换后保留原类型。 */
    public const POSITION_JSON = 'json';

    /** 查询参数中的数组和对象先编码为单个 JSON 字符串。 */
    public const POSITION_QUERY = 'query';

    /** 其余字符串位置：替换值须为标量，转成字符串。 */
    public const POSITION_TEXT = 'text';

    private const REFERENCE = '/^[A-Za-z_][A-Za-z0-9_]*(?:\.[^.{}\s]+)*$/D';

    /**
     * @param array $request 含占位符的 request
     * @param array $response 响应声明
     * @param ParamRules|null $params 独立模板的参数声明
     * @param list<array{ref: string, segments: list<string>, position: string}> $references 全部占位符
     */
    private function __construct(
        public readonly array $request,
        public readonly array $response,
        public readonly ?ParamRules $params,
        public readonly array $references,
    ) {
    }

    /**
     * 解析模板：检查占位符写法与位置，把占位符视为有值时模板须满足请求信封规则。
     * 带 params 时同时按参数声明检查占位符。
     */
    public static function fromArray(array $template): self
    {
        $unknown = array_diff(array_keys($template), ['params', 'request', 'response']);
        if ($unknown !== []) {
            throw new InvalidArgumentException('请求信封模板包含未定义的字段：' . implode('、', $unknown));
        }
        if (!is_array($template['request'] ?? null)) {
            throw new InvalidArgumentException('请求信封模板 request 须为对象');
        }
        $params = array_key_exists('params', $template) ? ParamRules::fromArray($template['params']) : null;
        $references = [];
        // 占位符替换为同时满足 Base64、请求头和路径段要求的示例值，检查模板其余部分。
        $probe = self::walk($template['request'], static function (string $ref, string $position) use (&$references): string {
            if (!preg_match(self::REFERENCE, $ref)) {
                throw new InvalidArgumentException("占位符 {{$ref}} 须写为 {根.路径}");
            }
            $references[] = ['ref' => $ref, 'segments' => explode('.', $ref), 'position' => $position];
            return 'AA==';
        });
        try {
            $envelope = Envelope::fromArray(['request' => $probe, 'response' => $template['response'] ?? null]);
        } catch (InvalidArgumentException $e) {
            throw new InvalidArgumentException('请求信封模板：' . $e->getMessage(), 0, $e);
        }
        $self = new self($template['request'], $envelope->response, $params, $references);
        if ($params !== null) {
            foreach ($references as $reference) {
                self::checkReference($params, $reference, "占位符 {{$reference['ref']}}");
            }
        }
        return $self;
    }

    public static function fromJson(string $json): self
    {
        $template = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        if (!$template instanceof stdClass) {
            throw new InvalidArgumentException('请求信封模板须为 JSON 对象');
        }
        return self::fromArray(self::fields($template));
    }

    /** 导出模板，可再次由 fromArray 解析。 */
    public function toArray(): array
    {
        return [
            ...($this->params === null ? [] : ['params' => $this->params->toArray()]),
            'request' => $this->request,
            'response' => $this->response,
        ];
    }

    /**
     * url 路径段须为必有值的标量，query 可引用结构化字段，其他文本位置须引用标量。
     * 所在协议声明参数根时调用，独立模板加载时自动调用。
     *
     * @param array{ref: string, segments: list<string>, position: string} $reference 占位符
     */
    public static function checkReference(ParamRules $roots, array $reference, string $label): void
    {
        $found = $roots->locate($reference['segments'], $label);
        if ($reference['position'] === self::POSITION_URL && (!$found['required'] || $found['open']
                || !in_array($found['type'], ParamRules::SCALAR_TYPES, true))) {
            throw new InvalidArgumentException("{$label} 位于 url 路径段，须引用必填的标量字段");
        }
        if ($reference['position'] === self::POSITION_TEXT && $found['type'] !== null
            && !in_array($found['type'], ParamRules::SCALAR_TYPES, true)) {
            throw new InvalidArgumentException("{$label} 位于字符串位置，引用的字段须为标量");
        }
    }

    /**
     * 绑定占位符并返回请求信封。取值为 null 时删除引用它的字段，url 路径段报错。
     *
     * @param callable(list<string>): mixed $resolve 按路径段取值
     */
    public function bind(callable $resolve): Envelope
    {
        $request = self::walk($this->request, static function (string $ref, string $position) use ($resolve): mixed {
            $value = $resolve(explode('.', $ref));
            if ($position === self::POSITION_JSON) {
                return $value;
            }
            if ($value === null) {
                if ($position === self::POSITION_URL) {
                    throw new InvalidArgumentException("请求参数 {$ref} 不能作为地址路径");
                }
                return null;
            }
            if ($position === self::POSITION_QUERY && (is_array($value) || $value instanceof stdClass)) {
                return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            if (!is_scalar($value)) {
                throw new InvalidArgumentException("请求参数 {$ref} 须为标量");
            }
            $text = is_bool($value) ? ($value ? 'true' : 'false') : (string)$value;
            // 空值及点路径段会使地址指向另一个接口。
            if ($position === self::POSITION_URL && in_array($text, ['', '.', '..'], true)) {
                throw new InvalidArgumentException("请求参数 {$ref} 不能作为地址路径");
            }
            return $text;
        });
        return Envelope::fromArray(['request' => $request, 'response' => $this->response]);
    }

    /** 独立模板：按 params 校验参数后绑定。 */
    public function bindParams(array|stdClass $values): Envelope
    {
        if ($this->params === null) {
            throw new InvalidArgumentException('请求信封模板未声明 params');
        }
        $values = $this->params->apply($values);
        return $this->bind(static fn(array $segments): mixed => self::valueAt($values, $segments));
    }

    /** 沿路径取值：对象按键名进入，列表按非负整数下标进入，路径不存在时返回 null。 */
    public static function valueAt(mixed $value, array $segments): mixed
    {
        foreach ($segments as $segment) {
            if ($value instanceof stdClass) {
                $value = property_exists($value, $segment) ? $value->{$segment} : null;
            } elseif (is_array($value)) {
                $value = array_key_exists($segment, $value) ? $value[$segment] : null;
            } else {
                return null;
            }
        }
        return $value;
    }

    /**
     * 遍历 request 的可替换位置。$replace 返回 null 时删除该字段；url 路径段的占位符可嵌在文本中。
     *
     * @param callable(string, string): mixed $replace 占位符引用、位置 => 替换值
     */
    private static function walk(array $request, callable $replace): array
    {
        if (isset($request['url']) && is_string($request['url'])) {
            preg_match('~^(https?://[^/?#]+)([^?#]*)(.*)$~isD', $request['url'], $parts);
            if ($parts === [] || preg_match('/[{}]/', $parts[1] . $parts[3])) {
                throw new InvalidArgumentException('请求地址的占位符须写在路径段内');
            }
            $request['url'] = $parts[1] . preg_replace_callback(
                '/\{([^{}]*)\}/',
                static fn(array $matches): string => rawurlencode((string)$replace($matches[1], self::POSITION_URL)),
                $parts[2],
            ) . $parts[3];
        }
        foreach (['query' => self::POSITION_QUERY, 'headers' => self::POSITION_TEXT] as $part => $position) {
            if (isset($request[$part]) && is_array($request[$part])) {
                $request[$part] = self::text($request[$part], $replace, position: $position);
            }
        }
        $body = $request['body'] ?? null;
        if (is_array($body)) {
            switch ($body['type'] ?? null) {
                case 'json':
                    if (array_key_exists('content', $body)) {
                        $body['content'] = self::json($body['content'], $replace);
                    }
                    break;
                case 'form':
                case 'text':
                    if (array_key_exists('content', $body)) {
                        $body['content'] = self::text($body['content'], $replace);
                    }
                    break;
                case 'binary':
                    $body = self::text($body, $replace, ['mime', 'source']);
                    break;
                case 'multipart':
                    if (is_array($body['parts'] ?? null)) {
                        foreach ($body['parts'] as $index => $part) {
                            if (is_array($part)) {
                                $body['parts'][$index] = self::text($part, $replace, ['name', 'value', 'filename', 'mime', 'source']);
                            }
                        }
                    }
                    break;
            }
            $request['body'] = $body;
        }
        return $request;
    }

    /**
     * 字符串位置：整值为占位符时替换，null 删除字段。对象中只处理 $keys 列出的键，source 只处理 content。
     */
    private static function text(mixed $value, callable $replace, ?array $keys = null, string $position = self::POSITION_TEXT): mixed
    {
        if (is_string($value)) {
            return preg_match('/^\{([^{}]*)\}$/D', $value, $matches) ? $replace($matches[1], $position) : $value;
        }
        if (!is_array($value)) {
            return $value;
        }
        $fields = [];
        foreach ($value as $key => $item) {
            if ($keys !== null && !in_array($key, $keys, true)) {
                $fields[$key] = $item;
                continue;
            }
            $item = $keys !== null && $key === 'source' && is_array($item)
                ? self::text($item, $replace, ['content'])
                : self::text($item, $replace, position: $position);
            if ($item !== null) {
                $fields[$key] = $item;
            }
        }
        return array_is_list($value) ? array_values($fields) : $fields;
    }

    /** JSON 请求体：整值为占位符的字符串替换为原类型的值，null 删除字段。 */
    private static function json(mixed $value, callable $replace): mixed
    {
        if (is_string($value)) {
            return preg_match('/^\{([^{}]*)\}$/D', $value, $matches) ? $replace($matches[1], self::POSITION_JSON) : $value;
        }
        if (!is_array($value) && !$value instanceof stdClass) {
            return $value;
        }
        $fields = [];
        foreach ((array)$value as $key => $item) {
            $item = self::json($item, $replace);
            if ($item !== null) {
                $fields[$key] = $item;
            }
        }
        if ($value instanceof stdClass) {
            return (object)$fields;
        }
        return array_is_list($value) ? array_values($fields) : $fields;
    }

    /** JSON 解析后的模板：请求体 content 与 schema 字面值保留对象形态，其余转为数组。 */
    private static function fields(mixed $value, string $field = ''): mixed
    {
        if (!is_array($value) && !$value instanceof stdClass) {
            return $value;
        }
        $fields = (array)$value;
        foreach ($fields as $key => $item) {
            if ($field === 'body' && $key === 'content' && ($fields['type'] ?? null) === 'json') {
                continue;
            }
            if ($field !== 'properties' && ($key === 'const' || $key === 'enum' || $key === 'default')) {
                continue;
            }
            $fields[$key] = self::fields($item, (string)$key);
        }
        return $fields;
    }
}

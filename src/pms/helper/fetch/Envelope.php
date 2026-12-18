<?php

namespace pms\helper\fetch;

use InvalidArgumentException;

/**
 * 请求信封：以 JSON 描述一次完整 HTTP 请求，可在项目、语言之间传递，由最终执行方发出。
 * 字段契约见 APM《请求信封格式》。
 */
final class Envelope
{
    public const METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'];

    public const BODY_TYPES = ['json', 'form', 'text', 'binary', 'multipart'];

    public const SOURCE_TYPES = ['base64', 'local'];

    public const RESPONSE_MODES = ['buffer', 'stream', 'download', 'discard'];

    public const BUFFER_FORMATS = ['raw', 'json', 'xml', 'text'];

    private const REQUEST_KEYS = ['method', 'url', 'query', 'headers', 'body', 'timeout', 'connect_timeout', 'options'];

    public const STREAM_FORMATS = ['raw', 'sse'];

    public const HTTP_VERSIONS = ['1.0', '1.1', '2'];

    private function __construct(
        public readonly array $request,
        public readonly array $response,
    ) {
    }

    /** 分别解析请求与响应声明，未定义的字段按错误处理。 */
    public static function fromArray(array $envelope): self
    {
        $unknown = array_diff(array_keys($envelope), ['request', 'response']);
        if ($unknown !== []) {
            throw new InvalidArgumentException('请求信封包含未定义的字段：' . implode('、', $unknown));
        }
        $request = $envelope['request'] ?? null;
        if (!is_array($request)) {
            throw new InvalidArgumentException('请求信封 request 须为对象');
        }
        $unknown = array_diff(array_keys($request), self::REQUEST_KEYS);
        if ($unknown !== []) {
            throw new InvalidArgumentException('请求信封 request 包含未定义的字段：' . implode('、', $unknown));
        }
        if (!array_key_exists('response', $envelope)) {
            throw new InvalidArgumentException('请求信封须声明 response');
        }
        $url = $request['url'] ?? null;
        if (!is_string($url) || !preg_match('#^https?://[^/\s]+#i', $url)) {
            throw new InvalidArgumentException('请求信封 url 须为绝对 http(s) 地址');
        }
        $method = $request['method'] ?? null;
        if (!is_string($method) || !in_array(strtoupper($method), self::METHODS, true)) {
            throw new InvalidArgumentException('请求信封 method 须为 ' . implode('、', self::METHODS));
        }
        $timeout = $request['timeout'] ?? null;
        $connectTimeout = $request['connect_timeout'] ?? 30;
        if (!is_int($timeout) || $timeout < 0 || !is_int($connectTimeout) || $connectTimeout < 0) {
            throw new InvalidArgumentException('请求信封 timeout、connect_timeout 须为非负整数秒');
        }

        return new self([
            'url' => $url,
            'method' => strtoupper($method),
            'query' => self::query($request['query'] ?? []),
            'headers' => self::headers($request['headers'] ?? []),
            'body' => self::body($request['body'] ?? null),
            'timeout' => $timeout,
            'connect_timeout' => $connectTimeout,
            'options' => self::options($request['options'] ?? []),
        ], self::response($envelope['response']));
    }

    /** JSON 请求体和 schema 的字面值保留对象、列表的区别。 */
    public static function fromJson(string $json): self
    {
        $envelope = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        if (!$envelope instanceof \stdClass) {
            throw new InvalidArgumentException('请求信封须为 JSON 对象');
        }
        return self::fromArray(self::fields($envelope));
    }

    private static function fields(mixed $value, string $field = ''): mixed
    {
        if (!is_array($value) && !$value instanceof \stdClass) {
            return $value;
        }
        $fields = (array)$value;
        foreach ($fields as $key => $item) {
            if ($field === 'body' && $key === 'content' && ($fields['type'] ?? null) === 'json') {
                continue;
            }
            if ($field !== 'properties' && ($key === 'const' || $key === 'enum')) {
                continue;
            }
            $fields[$key] = self::fields($item, (string)$key);
        }
        return $fields;
    }

    /** 输出规范化的信封，保留两个独立的声明。 */
    public function toArray(): array
    {
        return ['request' => $this->request, 'response' => $this->response];
    }

    /** 序列化时，空的键值映射也输出为 JSON 对象。 */
    public function toJson(): string
    {
        $data = $this->toArray();
        foreach (['query', 'headers'] as $field) {
            $data['request'][$field] = (object)$data['request'][$field];
        }
        foreach ($this->response['cases'] ?? [] as $i => $case) {
            $data['response']['cases'][$i]['output'] = (object)$case['output'];
            $data['response']['cases'][$i]['schema'] = ResponseSchema::toObject($case['schema']);
        }
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** 返回追加 query 后的完整地址。 */
    public function fullUrl(): string
    {
        $url = $this->request['url'];
        $pairs = [];
        foreach ($this->request['query'] as $name => $value) {
            foreach ((array)$value as $item) {
                $pairs[] = rawurlencode($name) . '=' . rawurlencode($item);
            }
        }
        if ($pairs === []) {
            return $url;
        }
        [$base, $fragment] = array_pad(explode('#', $url, 2), 2, null);
        return $base . (str_contains($base, '?') ? '&' : '?') . implode('&', $pairs)
            . ($fragment === null ? '' : '#' . $fragment);
    }

    /** @return list<string> 请求体引用的本地文件槽位，执行前由执行方绑定 */
    public function slots(): array
    {
        $body = $this->request['body'];
        $sources = match ($body['type'] ?? null) {
            'binary' => [$body['source']],
            'multipart' => array_column(array_filter($body['parts'], static fn(array $part) => isset($part['source'])), 'source'),
            default => [],
        };
        return array_values(array_unique(array_column(array_filter($sources, static fn(array $source) => $source['type'] === 'local'), 'slot')));
    }

    /** 替换指定请求字段，响应声明整体替换。 */
    public function with(array $changes): self
    {
        if (array_key_exists('request', $changes)) {
            if (!is_array($changes['request'])) {
                throw new InvalidArgumentException('请求信封 request 须为对象');
            }
            $changes['request'] = array_replace($this->request, $changes['request']);
        }
        return self::fromArray(array_replace($this->toArray(), $changes));
    }

    private static function query(mixed $query): array
    {
        if (!is_array($query)) {
            throw new InvalidArgumentException('请求信封 query 须为对象');
        }
        foreach ($query as $name => $value) {
            $values = is_array($value) ? $value : [$value];
            foreach ($values as $item) {
                if (!is_string($item)) {
                    throw new InvalidArgumentException('请求信封 query.' . $name . ' 须为字符串、字符串列表');
                }
            }
        }
        return $query;
    }

    private static function headers(mixed $headers): array
    {
        if (!is_array($headers)) {
            throw new InvalidArgumentException('请求信封 headers 须为对象');
        }
        foreach ($headers as $name => $values) {
            if (!is_string($name) || !preg_match('/^[!#$%&\'*+.^_`|~0-9A-Za-z-]+$/', $name)) {
                throw new InvalidArgumentException('请求信封 headers 名称无效：' . $name);
            }
            if (!is_array($values) || !array_is_list($values)) {
                throw new InvalidArgumentException('请求信封 headers.' . $name . ' 须为字符串列表');
            }
            foreach ($values as $value) {
                if (!is_string($value) || preg_match('/[\r\n]/', $value)) {
                    throw new InvalidArgumentException('请求信封 headers.' . $name . ' 的值须为单行字符串');
                }
            }
        }
        return $headers;
    }

    private static function body(mixed $body): ?array
    {
        if ($body === null) {
            return null;
        }
        if (!is_array($body) || !in_array($body['type'] ?? null, self::BODY_TYPES, true)) {
            throw new InvalidArgumentException('请求信封 body.type 须为 ' . implode('、', self::BODY_TYPES));
        }
        $keys = match ($body['type']) {
            'json', 'form', 'text' => ['type', 'content'],
            'binary' => ['type', 'mime', 'source'],
            'multipart' => ['type', 'parts'],
        };
        $unknown = array_diff(array_keys($body), $keys);
        if ($unknown !== []) {
            throw new InvalidArgumentException('请求信封 body 包含未定义的字段：' . implode('、', $unknown));
        }
        switch ($body['type']) {
            case 'json':
                if (!array_key_exists('content', $body)) {
                    throw new InvalidArgumentException('请求信封 json 请求体须提供 content');
                }
                return ['type' => 'json', 'content' => $body['content']];
            case 'form':
                return ['type' => 'form', 'content' => self::query($body['content'] ?? null)];
            case 'text':
                if (!is_string($body['content'] ?? null)) {
                    throw new InvalidArgumentException('请求信封 text 请求体 content 须为字符串');
                }
                return ['type' => 'text', 'content' => $body['content']];
            case 'binary':
                return [
                    'type' => 'binary',
                    'mime' => self::line($body['mime'] ?? null, 'body.mime'),
                    'source' => self::source($body['source'] ?? null, 'body.source'),
                ];
            case 'multipart':
                $parts = $body['parts'] ?? null;
                if (!is_array($parts) || !array_is_list($parts)) {
                    throw new InvalidArgumentException('请求信封 multipart 请求体 parts 须为列表');
                }
                foreach ($parts as $index => $part) {
                    $path = "body.parts.{$index}";
                    if (!is_array($part)) {
                        throw new InvalidArgumentException("请求信封 {$path} 须为对象");
                    }
                    $file = array_key_exists('source', $part);
                    $unknown = array_diff(array_keys($part), $file ? ['name', 'filename', 'mime', 'source'] : ['name', 'value']);
                    if ($unknown !== []) {
                        throw new InvalidArgumentException("请求信封 {$path} 包含未定义的字段：" . implode('、', $unknown));
                    }
                    $parts[$index] = $file ? [
                        'name' => self::line($part['name'] ?? null, "{$path}.name"),
                        'filename' => self::line($part['filename'] ?? null, "{$path}.filename"),
                        'mime' => self::line($part['mime'] ?? null, "{$path}.mime"),
                        'source' => self::source($part['source'], "{$path}.source"),
                    ] : [
                        'name' => self::line($part['name'] ?? null, "{$path}.name"),
                        'value' => is_string($part['value'] ?? null) ? $part['value'] : throw new InvalidArgumentException("请求信封 {$path}.value 须为字符串"),
                    ];
                }
                return ['type' => 'multipart', 'parts' => $parts];
        }
        throw new InvalidArgumentException('请求信封 body.type 无效');
    }

    /** 文件内容来源：base64 内联，local 为执行方绑定的本地文件槽位。 */
    private static function source(mixed $source, string $path): array
    {
        if (!is_array($source) || !in_array($source['type'] ?? null, self::SOURCE_TYPES, true)) {
            throw new InvalidArgumentException("请求信封 {$path}.type 须为 " . implode('、', self::SOURCE_TYPES));
        }
        if ($source['type'] === 'base64') {
            if (array_diff(array_keys($source), ['type', 'content']) !== []
                || !is_string($source['content'] ?? null) || base64_decode($source['content'], true) === false) {
                throw new InvalidArgumentException("请求信封 {$path} 须为 {type: base64, content: Base64 字符串}");
            }
            return ['type' => 'base64', 'content' => $source['content']];
        }
        if (array_diff(array_keys($source), ['type', 'slot']) !== []) {
            throw new InvalidArgumentException("请求信封 {$path} 须为 {type: local, slot: 槽位名}");
        }
        return ['type' => 'local', 'slot' => self::line($source['slot'] ?? null, "{$path}.slot")];
    }

    /** 非空的单行字符串。 */
    private static function line(mixed $value, string $path): string
    {
        if (!is_string($value) || $value === '' || preg_match('/[\r\n]/', $value)) {
            throw new InvalidArgumentException("请求信封 {$path} 须为非空的单行字符串");
        }
        return $value;
    }

    /** 接收方式必须声明：buffer 读取完整响应并匹配分支，stream 按块回调，download 写入本地文件，discard 只报告传输结果。 */
    private static function response(mixed $response): array
    {
        if (!is_array($response) || array_diff_key($response, array_flip(['mode', 'format', 'content_type', 'cases']))) {
            throw new InvalidArgumentException('请求信封 response 声明无效');
        }
        $mode = $response['mode'] ?? null;
        if (!in_array($mode, self::RESPONSE_MODES, true)) {
            throw new InvalidArgumentException('请求信封 response.mode 须为 ' . implode('、', self::RESPONSE_MODES));
        }
        if ($mode === 'download' || $mode === 'discard') {
            if (count($response) !== 1) {
                throw new InvalidArgumentException("{$mode} 只声明 response.mode");
            }
            return ['mode' => $mode];
        }
        if ($mode === 'stream') {
            if (array_diff(array_keys($response), ['mode', 'format']) !== []) {
                throw new InvalidArgumentException('stream 只声明 response.mode、format');
            }
            $format = $response['format'] ?? null;
            if (!in_array($format, self::STREAM_FORMATS, true)) {
                throw new InvalidArgumentException('stream 的 response.format 须为 raw、sse');
            }
            return ['mode' => $mode, 'format' => $format];
        }

        $format = $response['format'] ?? null;
        if (!in_array($format, self::BUFFER_FORMATS, true)) {
            throw new InvalidArgumentException('buffer 的 response.format 须为 ' . implode('、', self::BUFFER_FORMATS));
        }
        $contentType = $response['content_type'] ?? null;
        if ($contentType !== null && (!is_string($contentType) || !preg_match('~^[^/;\s]+/[^/;\s]+$~D', $contentType))) {
            throw new InvalidArgumentException('response.content_type 须为媒体类型');
        }
        if (($format === 'json' || $format === 'xml') && !array_key_exists('cases', $response)) {
            throw new InvalidArgumentException("buffer 的 {$format} 响应须声明 response.cases");
        }
        $cases = array_key_exists('cases', $response) ? $response['cases'] : [];
        if (!is_array($cases) || !array_is_list($cases) || (array_key_exists('cases', $response) && $cases === [])) {
            throw new InvalidArgumentException('response.cases 须为非空列表');
        }
        foreach ($cases as $i => $case) {
            $path = "response.cases.{$i}";
            if (!is_array($case) || array_diff_key($case, array_flip(['http_status', 'schema', 'result', 'output']))) {
                throw new InvalidArgumentException("{$path} 声明无效");
            }
            $codes = $case['http_status'] ?? null;
            if (!is_array($codes) || !$codes || !array_is_list($codes)
                || array_filter($codes, static fn($code) => !is_int($code) || $code < 100 || $code > 599)) {
                throw new InvalidArgumentException("{$path}.http_status 须为 HTTP 状态码列表");
            }
            if (!is_string($case['result'] ?? null) || trim($case['result']) === '') {
                throw new InvalidArgumentException("{$path}.result 须为调用方定义的非空标识");
            }
            $case += ['schema' => [], 'output' => []];
            ResponseSchema::validate($case['schema'], "{$path}.schema");
            if (!is_array($case['output'])) {
                throw new InvalidArgumentException("{$path}.output 须为映射");
            }
            foreach ($case['output'] as $name => $ref) {
                if (!is_string($name) || $name === '' || !is_string($ref) || !preg_match('~^[^./\s]+(?:\.[^./\s]+)*$~uD', $ref)) {
                    throw new InvalidArgumentException("{$path}.output 须声明字段名和点路径");
                }
            }
            $cases[$i] = $case;
        }
        $result = ['mode' => $mode, 'format' => $format];
        if ($contentType !== null) {
            $result['content_type'] = strtolower($contentType);
        }
        if (array_key_exists('cases', $response)) {
            $result['cases'] = $cases;
        }
        return $result;
    }

    private static function options(mixed $options): array
    {
        if (!is_array($options)) {
            throw new InvalidArgumentException('请求信封 options 须为对象');
        }
        $result = [
            'follow_redirects' => $options['follow_redirects'] ?? true,
            'max_redirects' => $options['max_redirects'] ?? 10,
            'verify_tls' => $options['verify_tls'] ?? false,
            'http_version' => $options['http_version'] ?? null,
            'proxy' => $options['proxy'] ?? null,
            'compressed' => $options['compressed'] ?? true,
            'user_agent' => $options['user_agent'] ?? null,
            'referer' => $options['referer'] ?? null,
            'tcp_keepalive' => $options['tcp_keepalive'] ?? true,
        ];
        foreach (['follow_redirects', 'verify_tls', 'compressed', 'tcp_keepalive'] as $key) {
            if (!is_bool($result[$key])) {
                throw new InvalidArgumentException('请求信封 options.' . $key . ' 须为布尔值');
            }
        }
        if (!is_int($result['max_redirects']) || $result['max_redirects'] < 0) {
            throw new InvalidArgumentException('请求信封 options.max_redirects 须为不小于 0 的整数');
        }
        if ($result['http_version'] !== null && !in_array($result['http_version'], self::HTTP_VERSIONS, true)) {
            throw new InvalidArgumentException('请求信封 options.http_version 须为 ' . implode('、', self::HTTP_VERSIONS));
        }
        foreach (['proxy', 'user_agent', 'referer'] as $key) {
            if ($result[$key] !== null && !is_string($result[$key])) {
                throw new InvalidArgumentException('请求信封 options.' . $key . ' 须为字符串');
            }
        }
        return $result;
    }
}

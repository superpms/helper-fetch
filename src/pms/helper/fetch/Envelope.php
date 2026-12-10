<?php

namespace pms\helper\fetch;

use InvalidArgumentException;

/**
 * 请求信封：以 JSON 描述一次完整 HTTP 请求，可在项目、语言之间传递，由最终执行方发出。
 * 字段契约见 APM《请求信封格式》。
 */
final class Envelope
{
    public const VERSION = 1;

    public const METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'];

    public const BODY_TYPES = ['json', 'form', 'text', 'base64', 'multipart'];

    public const RESPONSE_MODES = ['buffer', 'stream', 'download'];

    public const STREAM_FORMATS = ['raw', 'sse'];

    public const HTTP_VERSIONS = ['1.0', '1.1', '2'];

    /**
     * @param string $url 绝对 http(s) 地址，可带 query
     * @param string $method 请求方法
     * @param array<string, string|list<string>> $query 追加到地址的 query 参数
     * @param array<string, list<string>> $headers 请求头，名称对应值列表
     * @param array|null $body 请求体，null 表示无请求体
     * @param int $timeout 整体超时秒数，0 为永不超时
     * @param int $connectTimeout 建立连接超时秒数，0 为永不超时
     * @param array{mode: string, format?: string} $response 响应接收方式
     * @param array $options 传输选项
     */
    private function __construct(
        public readonly string $url,
        public readonly string $method,
        public readonly array $query,
        public readonly array $headers,
        public readonly ?array $body,
        public readonly int $timeout,
        public readonly int $connectTimeout,
        public readonly array $response,
        public readonly array $options,
    ) {
    }

    /**
     * 按信封字段构造请求，未传的可选字段取协议默认值。
     *
     * @param array $envelope 信封数组
     * @return self
     */
    public static function fromArray(array $envelope): self
    {
        if (($envelope['version'] ?? null) !== self::VERSION) {
            throw new InvalidArgumentException('请求信封 version 须为 ' . self::VERSION);
        }
        $url = $envelope['url'] ?? null;
        if (!is_string($url) || !preg_match('#^https?://[^/\s]+#i', $url)) {
            throw new InvalidArgumentException('请求信封 url 须为绝对 http(s) 地址');
        }
        $method = $envelope['method'] ?? null;
        if (!is_string($method) || !in_array(strtoupper($method), self::METHODS, true)) {
            throw new InvalidArgumentException('请求信封 method 须为 ' . implode('、', self::METHODS));
        }
        $timeout = $envelope['timeout'] ?? null;
        if (!is_int($timeout) || $timeout < 0) {
            throw new InvalidArgumentException('请求信封 timeout 须为不小于 0 的整数秒，0 为永不超时');
        }
        $connectTimeout = $envelope['connect_timeout'] ?? 30;
        if (!is_int($connectTimeout) || $connectTimeout < 0) {
            throw new InvalidArgumentException('请求信封 connect_timeout 须为不小于 0 的整数秒');
        }

        return new self(
            $url,
            strtoupper($method),
            self::query($envelope['query'] ?? []),
            self::headers($envelope['headers'] ?? []),
            self::body($envelope['body'] ?? null),
            $timeout,
            $connectTimeout,
            self::response($envelope['response'] ?? ['mode' => 'buffer']),
            self::options($envelope['options'] ?? []),
        );
    }

    /**
     * 解析 JSON 文本形式的信封。
     *
     * @param string $json 信封 JSON
     * @return self
     */
    public static function fromJson(string $json): self
    {
        $envelope = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($envelope)) {
            throw new InvalidArgumentException('请求信封须为 JSON 对象');
        }
        return self::fromArray($envelope);
    }

    /**
     * 输出完整信封数组，可选字段一并展开。
     *
     * @return array
     */
    public function toArray(): array
    {
        return [
            'version' => self::VERSION,
            'url' => $this->url,
            'method' => $this->method,
            'query' => (object)$this->query,
            'headers' => (object)$this->headers,
            'body' => $this->body,
            'timeout' => $this->timeout,
            'connect_timeout' => $this->connectTimeout,
            'response' => $this->response,
            'options' => $this->options,
        ];
    }

    /**
     * 输出信封 JSON。
     *
     * @return string
     */
    public function toJson(): string
    {
        return json_encode($this->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * 返回追加 query 后的完整地址。
     *
     * @return string
     */
    public function fullUrl(): string
    {
        if ($this->query === []) {
            return $this->url;
        }
        $pairs = [];
        foreach ($this->query as $name => $value) {
            foreach ((array)$value as $item) {
                $pairs[] = rawurlencode($name) . '=' . rawurlencode($item);
            }
        }
        return $this->url . (str_contains($this->url, '?') ? '&' : '?') . implode('&', $pairs);
    }

    /**
     * 复制信封并替换指定字段，用于转发链路改写地址、追加请求头。
     *
     * @param array $changes 需要替换的信封字段
     * @return self
     */
    public function with(array $changes): self
    {
        return self::fromArray([...json_decode($this->toJson(), true), ...$changes]);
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
            case 'base64':
                if (!is_string($body['content'] ?? null) || base64_decode($body['content'], true) === false) {
                    throw new InvalidArgumentException('请求信封 base64 请求体 content 须为 Base64 字符串');
                }
                return ['type' => 'base64', 'content' => $body['content']];
            case 'multipart':
                $fields = $body['fields'] ?? [];
                if (!is_array($fields)) {
                    throw new InvalidArgumentException('请求信封 multipart 请求体 fields 须为对象');
                }
                foreach ($fields as $name => $value) {
                    if (!is_string($value)) {
                        throw new InvalidArgumentException('请求信封 multipart 字段 ' . $name . ' 须为字符串');
                    }
                }
                $files = $body['files'] ?? [];
                if (!is_array($files) || !array_is_list($files)) {
                    throw new InvalidArgumentException('请求信封 multipart 请求体 files 须为列表');
                }
                foreach ($files as $index => $file) {
                    if (!is_array($file) || !is_string($file['field'] ?? null) || !is_string($file['filename'] ?? null)
                        || !is_string($file['mime'] ?? null) || !is_string($file['content'] ?? null)
                        || base64_decode($file['content'], true) === false) {
                        throw new InvalidArgumentException('请求信封 multipart files.' . $index . ' 须含 field、filename、mime 与 Base64 content');
                    }
                }
                return ['type' => 'multipart', 'fields' => $fields, 'files' => $files];
        }
        throw new InvalidArgumentException('请求信封 body.type 无效');
    }

    private static function response(mixed $response): array
    {
        if (!is_array($response) || !in_array($response['mode'] ?? null, self::RESPONSE_MODES, true)) {
            throw new InvalidArgumentException('请求信封 response.mode 须为 ' . implode('、', self::RESPONSE_MODES));
        }
        if ($response['mode'] !== 'stream') {
            return ['mode' => $response['mode']];
        }
        $format = $response['format'] ?? 'raw';
        if (!in_array($format, self::STREAM_FORMATS, true)) {
            throw new InvalidArgumentException('请求信封 response.format 须为 ' . implode('、', self::STREAM_FORMATS));
        }
        return ['mode' => 'stream', 'format' => $format];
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

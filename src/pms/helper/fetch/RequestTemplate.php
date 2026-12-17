<?php

declare(strict_types=1);

namespace pms\helper\fetch;

use InvalidArgumentException;
use stdClass;

/** 绑定请求信封中的占位符。传输选项和响应声明由设计方固定。 */
final class RequestTemplate
{
    /** 取值方返回此值时，删除引用该占位符的字段。 */
    public const OMIT = "\0omit";

    /**
     * 替换 query、headers、body 中的完整占位符。JSON 值保留原类型，其余位置按字符串传输。
     *
     * @param array $request 请求信封的 request
     * @param callable(string): mixed $resolve 按引用路径取值
     * @param bool $path 是否替换 url 路径段内的占位符，默认地址固定
     */
    public static function bind(array $request, callable $resolve, bool $path = false): array
    {
        if ($path) {
            $request['url'] = self::url($request['url'], $resolve);
        }
        foreach (['query', 'headers', 'body'] as $part) {
            if (isset($request[$part])) {
                $json = $part === 'body' && $request['body']['type'] === 'json';
                $request[$part] = self::value($request[$part], $resolve, $json);
            }
        }
        return $request;
    }

    private static function value(mixed $value, callable $resolve, bool $json): mixed
    {
        if (is_array($value) || $value instanceof stdClass) {
            $fields = [];
            foreach ((array)$value as $key => $item) {
                $item = self::value($item, $resolve, $json);
                if ($item !== self::OMIT) {
                    $fields[$key] = $item;
                }
            }
            if ($value instanceof stdClass) {
                return (object)$fields;
            }
            return array_is_list($value) ? array_values($fields) : $fields;
        }
        if (!is_string($value) || !preg_match('/^\{([^{}\s]+)\}$/D', $value, $matches)) {
            return $value;
        }
        $resolved = $resolve($matches[1]);
        return $json || $resolved === self::OMIT ? $resolved : self::text($matches[1], $resolved);
    }

    /** 占位符只能写在路径部分，协议、域名、查询串固定。 */
    private static function url(string $url, callable $resolve): string
    {
        preg_match('~^(https?://[^/?#]+)([^?#]*)(.*)$~isD', $url, $parts);
        if (preg_match('/[{}]/', $parts[1] . $parts[3])) {
            throw new InvalidArgumentException('请求地址的占位符须写在路径段内');
        }
        return $parts[1] . preg_replace_callback('/\{([^{}\s]+)\}/', static function (array $matches) use ($resolve): string {
            $value = $resolve($matches[1]);
            $text = $value === self::OMIT ? '' : self::text($matches[1], $value);
            // 空值及点路径段会使地址指向另一个接口。
            if (in_array($text, ['', '.', '..'], true)) {
                throw new InvalidArgumentException("请求参数 {$matches[1]} 不能作为地址路径");
            }
            return rawurlencode($text);
        }, $parts[2]) . $parts[3];
    }

    private static function text(string $ref, mixed $value): string
    {
        if (!is_scalar($value)) {
            throw new InvalidArgumentException("请求参数 {$ref} 须为标量");
        }
        return is_bool($value) ? ($value ? 'true' : 'false') : (string)$value;
    }
}

# Response 响应读取

`pms\helper\fetch\Response` 是 `Client::execute()` 的返回对象。它保留 cURL 原始返回值、cURL 句柄和请求前置选项，并提供响应体、JSON、XML 和 cURL info 的读取方法。使用请求信封时，调用 `getResult()` 和 `getOutput()` 读取[响应分支](../reference/api.md#响应分支)的标识和输出字段。

## 构造行为

构造函数接收：

- `mixed $raw`：`curl_exec()` 的原始返回值。
- `\CurlHandle $handler`：请求使用的 cURL 句柄。
- `array $options`：执行前的 cURL 选项。
- `array $declaration` 为信封的响应声明，默认空数组。

## Body

```php
$body = $response->getBody();
```

默认 `Client` 的 `CURLOPT_HEADER` 是 `0`，因此常规 GET/POST 请求下：

- `getRaw()` 返回 cURL 原始返回值。
- `getBody()` 与 `getRaw()` 通常相同。
- `getHeaders()` 和 `getCookie()` 不会自动有值。

## JSON

```php
$object = $response->getJsonBody();
$array = $response->getJsonBody(true);
```

`getJsonBody(bool $toArray = false)` 解码字符串响应体，JSON 无效时返回 `null`。

调用方如果需要数组，必须传 `true`。server 端直接使用 `Client` 的地址同步逻辑就是通过 `getJsonBody(true)` 取得数组后继续判断字段。

## XML

```php
$array = $response->getXmlBody(true);
```

`getXmlBody(bool $toArray = false)` 会：

1. `simplexml_load_string($this->body)`
2. 失败时返回 `null`
3. 成功时把 SimpleXML 编码为 JSON 字符串
4. JSON 字符串有效时再 `json_decode()`

这个方法面向简单 XML 转对象或数组读取。复杂 XML 的属性、命名空间、CDATA 处理能力取决于 `simplexml_load_string()` 和 JSON 转换结果。

## Header 与 Cookie

设置 `CURLOPT_HEADER` 后，`formatRaw()` 按 `CURLINFO_HEADER_SIZE` 分离头部与正文，保留正文中的空行。`getHeaders()` 返回最终响应头的键值映射，同名键保留最后一个值。`getCookie()` 返回各个 Set-Cookie 的名值列表。未开启时分别返回空数组和 `null`。

## cURL 信息

`getInfo(CURLINFO_HTTP_CODE)` 读取 HTTP 状态码。`getErrno()` 与 `getError()` 读取传输错误。

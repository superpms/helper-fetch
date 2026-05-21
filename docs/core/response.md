# Response 响应读取

`pms\helper\fetch\Response` 是 `Client::execute()` 的返回对象。它保留 cURL 原始返回值、cURL 句柄和请求前置选项，并提供响应体、JSON、XML 和 cURL info 的读取方法。Header/Cookie 相关方法在当前源码中存在实现边界，维护者不能把它当成稳定可用的 Header 数组能力。

## 构造行为

构造函数接收：

- `mixed $raw`：`curl_exec()` 的原始返回值。
- `\CurlHandle $handler`：请求使用的 cURL 句柄。
- `array $options`：执行前的 cURL 选项。

如果 `$options[CURLOPT_HEADER]` 存在且为真，构造函数会调用 `formatRaw()` 拆解原始响应；否则把 `$raw` 直接作为 body。需要注意，Header 开启路径当前还会把 `$this->handler` 覆盖为解析后的 `$header` 字符串，而 `$handler` 属性声明为 `\CurlHandle`，这是明确的类型风险。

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

`getJsonBody(bool $toArray = false)` 会先检查 body 非空，并通过 `json_validate($this->body)` 判断是否为有效 JSON。有效时返回 `json_decode($this->body, $toArray)`，否则返回 `null`。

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

## Header 与 Cookie 实现边界

```php
$headers = $response->getHeaders();
$cookie = $response->getCookie();
```

Header/Cookie 只有在请求时让 cURL 返回 Header 内容后才会进入拆解路径。当前包内最直接的触发方式是：

- `Client::setData()` 的 `HEAD` 分支设置 `CURLOPT_HEADER => 1`
- 调用方通过 `addOptions(CURLOPT_HEADER, 1)` 显式设置

进入该路径后，`formatRaw()` 当前按 `\r\n\r\n` 分隔响应块，提取最后一段作为 body，并从 Header 文本中读取：

- `Set-Cookie:` 后第一个分号前的内容作为 Cookie 列表。
- `Header-Name: value` 形式的行作为 Header 键值。

但当前构造函数对拆解结果的处理不是稳定 Header 能力：

- `formatRaw()` 会把解析出的 Header 数组 `json_encode()` 成字符串并作为 `$header` 返回。
- 构造函数随后执行 `$this->handler = $header`，把声明为 `\CurlHandle` 的 `$handler` 属性覆盖成字符串，可能触发类型错误，也会破坏后续 `getInfo()` 依赖的 cURL 句柄。
- 构造函数只给 `$this->cookie` 和 `$this->body` 赋值，没有给 `$this->headers` 赋值。
- `getHeaders(): array` 实际返回 `$this->headers`，而该属性默认是 `null`；这会和 `array` 返回类型冲突。

因此，Header 开启路径当前应被视为维护者需要修复或谨慎隔离的实现边界，而不是正常可用的 Header 数组读取能力。调用方如果需要稳定读取 Header，应先修正 `Response` 的 Header 存储和 handler 保留逻辑，再依赖 `getHeaders()`。

## cURL info

```php
$statusCode = $response->getInfo(CURLINFO_HTTP_CODE);
$effectiveUrl = $response->getInfo(CURLINFO_EFFECTIVE_URL);
```

`getInfo(int $opt)` 直接返回 `curl_getinfo($this->handler, $opt)`。它适合读取 HTTP 状态码、最终 URL、总耗时、下载大小、Content-Type 等 cURL 运行信息。

## 返回结构小结

- 原始响应：`getRaw()`
- 响应体：`getBody()`
- JSON：`getJsonBody(false|true)`
- XML：`getXmlBody(false|true)`
- Cookie：`getCookie()`，仅 Header 拆解路径可能赋值，当前仍受该路径风险影响。
- Header：`getHeaders()`，当前不是稳定可用能力，存在 headers 未赋值和返回类型冲突风险。
- cURL 信息：`getInfo(CURLINFO_*)`

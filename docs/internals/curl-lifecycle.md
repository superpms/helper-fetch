# cURL 生命周期与执行细节

本文说明 `Client` 到 `Response` 的内部执行顺序，帮助维护者判断应该改请求构建、cURL 选项还是响应解析。

## 生命周期

```text
new Client()
  -> curl_init()
  -> 修改 $options
  -> execute()
  -> curl_setopt_array()
  -> curl_exec()
  -> new Response()
  -> Client 析构时 curl_close()
```

`Client` 的 cURL 句柄保存在 `$handler` 中。一个 `Client` 实例复用同一个句柄；常规使用方式是一次请求创建一个实例。

## 选项应用时机

链式方法只修改 `$options` 数组，不会立即调用 `curl_setopt()`。真正把选项写入 cURL 句柄的时机是 `execute()` 中的 `curl_setopt_array($this->handler, $this->options)`。

因此，如果调用方在 `execute()` 前多次覆盖同一个 cURL 选项，最后一次写入 `$options` 的值会生效。

## addOptions 行为

```php
$client->addOptions(CURLOPT_TIMEOUT, 10);
$client->addOptions([
    CURLOPT_SSL_VERIFYPEER => 1,
    CURLOPT_SSL_VERIFYHOST => 2,
]);
```

`addOptions(array|int $option, mixed $value = null)` 的意图是支持单个选项和批量选项。维护时需要注意当前源码分支：

- 当 `$value !== null` 且 `$option` 不是数组时，写入 `$this->options[$option] = $value`。
- 其他情况会执行 `array_merge($this->options, [$option => $value])`。

批量传数组时，当前实现并不会直接把数组平铺合并为多个 cURL 选项。需要扩展批量覆盖能力时，应先修正这个分支，并同步补文档和测试。

## Header 解析触发条件与风险

默认选项 `CURLOPT_HEADER` 是 `0`，所以大多数响应不会进入 Header/Cookie 拆解。只有当执行前选项中 `CURLOPT_HEADER` 为真时，`Response` 才会调用 `formatRaw()`。

当前 Header 开启路径存在明确实现风险：

- `formatRaw()` 返回的 `$header` 是 JSON 字符串。
- 构造函数执行 `$this->handler = $header`，会把 typed `\CurlHandle` 属性覆盖成字符串。
- `$this->headers` 没有被赋值。
- `getHeaders(): array` 返回默认 `null` 时会和返回类型冲突。

所以当前代码不能把 Header 拆解视为稳定可用能力。维护者若要支持 Header 读取，应保留原 cURL handler，把解析后的 Header 数组写入 `$this->headers`，并重新确认 `getInfo()`、`getHeaders()`、`getCookie()` 的行为。

当前 `setData()` 的 `HEAD` 分支只设置 `CURLOPT_HEADER => 1`，没有设置 `CURLOPT_NOBODY`。如果维护真正的 HEAD 请求语义，需要同时核对 cURL 方法、是否读取 body、远端返回和 `Response::formatRaw()` 拆解。

## 异常触发点

`Client::execute()` 当前在 `curl_exec()` 前检查：

```php
if (curl_errno($this->handler)) {
    throw new \Exception(curl_error($this->handler), curl_errno($this->handler));
}
```

这不是一次完整的“执行后错误检查”。如果要增强传输错误处理，应把 `curl_exec()` 的返回值和执行后的 `curl_errno()` 一起纳入设计，并评估现有调用方对异常的承受能力。

## Response 与句柄

`Response` 保存执行后的 cURL 句柄，用于 `getInfo()`。调用方读取 `getInfo()` 时，实际走的是 `curl_getinfo($this->handler, $opt)`。

如果后续改成复用同一个 `Client` 连续发送多个请求，要注意 `Response` 中保存的是同一个句柄引用；后续请求可能影响旧响应对象读取 cURL info 的语义。当前 server 端常见形态是一次请求一个 `Client`，不会触发这个问题。

## 当前实现中应谨慎改动的点

- `setData()` 依赖先设置 `CURLOPT_CUSTOMREQUEST`。
- `addCookie()` 的 key/value 分支内部变量名不一致。
- `formatRaw()` 对多段响应、重定向 Header、Header 数组返回结构的处理比较粗糙。
- Header 开启路径会把 `$handler` 从 `\CurlHandle` 覆盖成 Header 字符串，且没有给 `$headers` 赋值。
- `getHeaders()` 声明返回 `array`，但当前会返回默认 `null`，存在返回类型冲突风险。

这些都是当前代码事实，不应在文档中包装成已完善能力。维护者需要改动时，应先补测试或最小复现实例。

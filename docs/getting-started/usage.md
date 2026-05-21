# 快速开始

## 包定位

`superpms/helper-fetch` 是一个按需实例化的轻量 cURL 包。当前源码只有两个公开类：

- `pms\helper\fetch\Client`
- `pms\helper\fetch\Response`

它不读取项目配置，不注册服务，不绑定框架容器，也没有自动挂载入口。调用方负责准备 URL、请求方法、参数、请求头和后续业务解析。

## 安装前提

`composer.json` 声明的运行要求是：

- `php >= 8.1`
- `ext-curl`

自动加载规则是 `pms\\` 指向 `src/pms/`，因此包内类以 `pms\helper\fetch` 命名空间暴露。

server 端当前在 `server/composer.json` 中依赖：

```json
"superpms/helper-fetch": "^1.0.0"
```

## 直接 GET 请求

```php
use pms\helper\fetch\Client;

$response = (new Client())
    ->setUrl('https://example.com/api')
    ->setMethod('GET')
    ->setData(['keyword' => 'test'])
    ->execute();

$body = $response->getBody();
$json = $response->getJsonBody(true);
```

`GET` 下调用 `setData()` 时：

- 数组或对象会通过 `http_build_query()` 转成查询字符串。
- 字符串会按原样作为查询串追加。
- URL 没有 `?` 时追加 `?params`，已有 `?` 时追加 `&params`。

## POST 请求

```php
use pms\helper\fetch\Client;

$response = (new Client())
    ->setUrl('https://example.com/api')
    ->setMethod('POST')
    ->addHeader('content-type', 'application/json;charset=utf-8')
    ->setData(json_encode(['name' => 'demo'], JSON_UNESCAPED_UNICODE))
    ->execute();
```

`POST` 下调用 `setData()` 会设置：

- `CURLOPT_POST = 1`
- `CURLOPT_POSTFIELDS = $data`

包不会自动把数组编码为 JSON。需要 JSON、表单字符串或其他格式时，由调用方先完成编码并设置对应 Header。

## 当前 server 端使用形态

当前 server 端有两类使用方式：

- 直接实例化 `Client`：例如地址同步逻辑调用腾讯地图接口后使用 `getJsonBody(true)` 读取数组。
- 通过 `helper-hrb` 间接调用：`HRBClient` 内部 new `Client()`，合并上层请求对象的 Header、参数和 Query 后执行请求，再把 `Response` 交给 `after()` 和 callback。

这说明 `helper-fetch` 在 server 中承担的是底层 HTTP 执行器职责。具体业务参数、签名、回调转换和错误语义应由直接调用方或上层包负责。

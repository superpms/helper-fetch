<?php

declare(strict_types=1);

namespace pms\helper\fetch;

use stdClass;

final class JsonValue
{
    /** 保留可按关联数组访问的字段，并保留无法由 PHP 数组等价表示的 JSON 对象。 */
    public static function forPhp(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $fields = array_map(self::forPhp(...), (array)$value);
            return array_is_list($fields) ? (object)$fields : $fields;
        }
        return is_array($value) ? array_map(self::forPhp(...), $value) : $value;
    }
}

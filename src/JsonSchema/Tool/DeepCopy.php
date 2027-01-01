<?php

declare(strict_types=1);

namespace JsonSchema\Tool;

use JsonSchema\Exception\JsonDecodingException;
use JsonSchema\Exception\RuntimeException;

class DeepCopy
{
    /**
     * @param mixed $input
     *
     * @return mixed
     */
    public static function copyOf($input)
    {
        $json = json_encode($input);
        if (JSON_ERROR_NONE < $error = json_last_error()) {
            throw new JsonDecodingException($error);
        }

        if ($json === false) {
            throw new RuntimeException('Failed to encode input to JSON: ' . json_last_error_msg());
        }

        return self::restoreArrays(json_decode($json), $input);
    }

    /**
     * JSON does not tell associative arrays from objects, so follow the types of the input
     *
     * @param mixed $copy
     * @param mixed $input
     *
     * @return mixed
     */
    private static function restoreArrays($copy, $input)
    {
        if (is_array($input)) {
            $copy = (array) $copy;
            foreach ($copy as $key => $value) {
                $copy[$key] = self::restoreArrays($value, $input[$key]);
            }
        } elseif (is_object($input) && is_object($copy) && !$input instanceof \JsonSerializable) {
            foreach (get_object_vars($input) as $key => $value) {
                $copy->{$key} = self::restoreArrays($copy->{$key}, $value);
            }
        }

        return $copy;
    }
}

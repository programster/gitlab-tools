<?php

/*
 * Reads typed fields from the objects in GitLab's JSON responses, throwing an exception that names the field when one
 * is missing or of the wrong type, rather than letting a TypeError surface somewhere less obvious. For the SDK's own
 * use only.
 */

namespace Programster\GitlabSdk\Internal;

use Programster\GitlabSdk\Enums\CiStatus;
use Programster\GitlabSdk\Exceptions\ExceptionUnexpectedResponse;

final class ApiObjectReader
{
    /**
     * @throws ExceptionUnexpectedResponse - if the field is missing or isn't an integer.
     */
    public static function readInt(\stdClass $data, string $field) : int
    {
        $value = $data->$field ?? null;

        if (!is_int($value))
        {
            throw self::createWrongTypeException($field, "an integer", $value);
        }

        return $value;
    }


    /**
     * Read an integer field that GitLab may leave out or set to null, such as a size it doesn't know.
     * @return int|null - the value, or null if GitLab didn't give one.
     * @throws ExceptionUnexpectedResponse - if the field is set to something other than an integer.
     */
    public static function readNullableInt(\stdClass $data, string $field) : ?int
    {
        $value = $data->$field ?? null;

        if ($value !== null && !is_int($value))
        {
            throw self::createWrongTypeException($field, "an integer or null", $value);
        }

        return $value;
    }


    /**
     * @throws ExceptionUnexpectedResponse - if the field is missing or isn't a string.
     */
    public static function readString(\stdClass $data, string $field) : string
    {
        $value = $data->$field ?? null;

        if (!is_string($value))
        {
            throw self::createWrongTypeException($field, "a string", $value);
        }

        return $value;
    }


    /**
     * Read a string field that GitLab may leave out or set to null, such as a description that was never written.
     * @return string - the value, or an empty string if GitLab didn't give one.
     * @throws ExceptionUnexpectedResponse - if the field is set to something other than a string.
     */
    public static function readStringOrEmpty(\stdClass $data, string $field) : string
    {
        $value = $data->$field ?? null;

        if ($value !== null && !is_string($value))
        {
            throw self::createWrongTypeException($field, "a string or null", $value);
        }

        return (string) $value;
    }


    /**
     * Read a string field that GitLab may leave out or set to null, where null means something different from an
     * empty string (e.g. a digest it couldn't work out).
     *
     * @throws ExceptionUnexpectedResponse - if the field is set to something other than a string.
     */
    public static function readNullableString(\stdClass $data, string $field) : ?string
    {
        $value = $data->$field ?? null;

        if ($value !== null && !is_string($value))
        {
            throw self::createWrongTypeException($field, "a string or null", $value);
        }

        return $value;
    }


    /**
     * Read a field holding a list of strings, such as an issue's labels.
     * @return string[]
     * @throws ExceptionUnexpectedResponse - if the field is missing, isn't a list, or holds anything but strings.
     */
    public static function readStringList(\stdClass $data, string $field) : array
    {
        $value = $data->$field ?? null;

        if (!is_array($value) || !array_is_list($value))
        {
            throw self::createWrongTypeException($field, "a list", $value);
        }

        foreach ($value as $element)
        {
            if (!is_string($element))
            {
                throw self::createWrongTypeException("{$field}[]", "a string", $element);
            }
        }

        return $value;
    }


    /**
     * @throws ExceptionUnexpectedResponse - if the field is missing or isn't an object.
     */
    public static function readObject(\stdClass $data, string $field) : \stdClass
    {
        $value = $data->$field ?? null;

        if (!($value instanceof \stdClass))
        {
            throw self::createWrongTypeException($field, "an object", $value);
        }

        return $value;
    }


    /**
     * Read an ISO 8601 date and time, e.g. "2026-11-27T10:47:38.229Z", that GitLab may leave out or set to null (e.g.
     * a multi-architecture image's build time, which GitLab can't read from its manifest).
     *
     * @return int|null - the UTC Unix timestamp, or null if GitLab didn't give one.
     *
     * @throws ExceptionUnexpectedResponse - if the field is set to something that isn't a date and time.
     */
    public static function readNullableTimestamp(\stdClass $data, string $field) : ?int
    {
        $value = self::readNullableString($data, $field);

        if ($value === null)
        {
            $timestamp = null;
        }
        else
        {
            try
            {
                # A date without a time zone, e.g. a token's expiry date, is in UTC.
                $timestamp = new \DateTimeImmutable($value, new \DateTimeZone('UTC'))->getTimestamp();
            }
            catch (\Exception $exception)
            {
                $message = "GitLab's {$field} field should be a date and time, but was " . json_encode($value) . ".";
                throw new ExceptionUnexpectedResponse($message, 0, $exception);
            }
        }

        return $timestamp;
    }


    /**
     * Read an ISO 8601 date and time, e.g. "2026-11-27T10:47:38.229Z", that GitLab always gives.
     * @return int - the UTC Unix timestamp.
     * @throws ExceptionUnexpectedResponse - if the field is missing, or isn't a date and time.
     */
    public static function readTimestamp(\stdClass $data, string $field) : int
    {
        $timestamp = self::readNullableTimestamp($data, $field);

        if ($timestamp === null)
        {
            throw self::createWrongTypeException($field, "a date and time", null);
        }

        return $timestamp;
    }


    /**
     * Read a pipeline's or job's status.
     * @throws ExceptionUnexpectedResponse - if the field is missing, or isn't a status this SDK knows of.
     */
    public static function readCiStatus(\stdClass $data, string $field) : CiStatus
    {
        $value = self::readString($data, $field);
        $status = CiStatus::tryFrom($value);

        if ($status === null)
        {
            $message = "GitLab's {$field} field is an unknown status: " . json_encode($value);
            throw new ExceptionUnexpectedResponse($message);
        }

        return $status;
    }


    private static function createWrongTypeException(
        string $field,
        string $expected,
        mixed $value
    ) : ExceptionUnexpectedResponse
    {
        $actual = ($value === null) ? "missing" : get_debug_type($value);
        return new ExceptionUnexpectedResponse("GitLab's {$field} field should be {$expected}, but was {$actual}.");
    }
}

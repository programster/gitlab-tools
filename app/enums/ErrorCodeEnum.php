<?php

/*
 * The application-specific error codes in the API's error responses, which let the front end tell apart failures
 * that share an HTTP status, e.g. { "error": { "message": "...", "code": 2 } }.
 */

enum ErrorCodeEnum : int
{
    case UNKNOWN = -1;
    case NO_SUCH_ENDPOINT = 1;
    case INVALID_JSON = 2;
    case MISSING_IMAGES = 3;
    case INVALID_IMAGE = 4;
    case TOO_MANY_IMAGES = 5;
    case CROSS_SITE_REQUEST = 6;
    case GITLAB_REQUEST_FAILED = 7;
    case INVALID_EXPORT_SIGNATURE = 8;
    case METHOD_NOT_ALLOWED = 9;
    case NOT_CONFIGURED = 10;
    case INVALID_SETTINGS = 11;
    case MISSING_ACCESS_TOKEN = 12;
    case INVALID_LOG_FILTER = 13;
    case INVALID_PIPELINES_WINDOW = 14;
    case UNREACHABLE_PUBLIC_URL = 15;
    case INVALID_EXPORT_FILES = 16;
    case INVALID_PROJECT_IDS = 17;
    case INVALID_VARIABLE = 18;
    case VARIABLE_ALREADY_EXISTS = 19;
    case SIGN_IN_REQUIRED = 20;
}

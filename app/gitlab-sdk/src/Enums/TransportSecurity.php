<?php

/*
 * Whether the SDK may talk to GitLab over plain HTTP. Every request carries the access token, so over plain HTTP anyone
 * on the network between here and GitLab could read it, and act as you until it expires.
 */

namespace Programster\GitlabSdk\Enums;

enum TransportSecurity
{
    # Refuse a GitLab URL that doesn't start with https://. The safe default.
    case REQUIRE_HTTPS;

    # Also allow http://, e.g. for a GitLab only reachable on a trusted local network.
    case ALLOW_PLAIN_HTTP;
}

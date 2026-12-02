<?php

// Deprecated from PHP 8.4: the parameter is typed User but defaults to null without `?`.
function notify(User $user = null): void
{
}

// Fine on every version: nullability is explicit.
function remind(?User $user = null): void
{
}

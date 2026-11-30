<?php

declare (strict_types=1);
function validation_required(array $input, array $fields): array
{
    $errors = [];
    foreach ($fields as $field => $label) {
        if (!isset($input[$field]) || trim((string) $input[$field]) === '') {
            $errors[$field] = "{$label} is required.";
        }
    }
    return $errors;
}

<?php

declare (strict_types=1);
final class PhilippinePhone
{
    public function __construct(&$database = null)
    {
        $this->database =& $database;
    }
    private $database;
    public function normalize(?string $input): ?string
    {
        $input = trim($input ?? '');
        if ($input === '') {
            return null;
        }
        if (!preg_match('/\A[+\d\s().-]+\z/u', $input)) {
            throw new DomainException('Enter a valid Philippine mobile number.');
        }
        $digits = preg_replace('/\D/', '', $input);
        if (str_starts_with($digits, '0063')) {
            $digits = substr($digits, 4);
        } elseif (str_starts_with($digits, '63')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }
        if (!preg_match('/\A9\d{9}\z/', $digits)) {
            throw new DomainException('Enter a Philippine mobile number, such as 0917 123 4567.');
        }
        return '+63' . $digits;
    }
}

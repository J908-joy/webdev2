<?php
declare(strict_types=1);

/**
 * Server-side validation.
 *
 * Every validator returns either NULL (valid) or a human-readable error
 * message. Pages collect the messages in an array and re-display the form with
 * the user's input intact, which is the behaviour the coursework requires.
 */

const CONSULTATION_METHODS = ['Mobile Money', 'Cash', 'Card', 'Insurance'];
const PAYMENT_STATUSES = ['Paid', 'Unpaid'];
const APPOINTMENT_STATUSES = ['Confirmed', 'Completed', 'Cancelled'];
const OPENING_TIME = '09:00';
const CLOSING_TIME = '17:00';

function validate_person_name(string $value, string $field = 'name'): ?string
{
    if (preg_match('/^.{3,120}$/us', $value) !== 1) {
        return "Please enter a valid {$field} (3 to 120 characters).";
    }

    return null;
}

function validate_email(string $value): ?string
{
    if ($value === '' || strlen($value) > 254 || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
        return 'Please enter a valid email address.';
    }

    return null;
}

function validate_phone(string $value): ?string
{
    if (preg_match('/^\+?[0-9][0-9\s()-]{6,30}$/', $value) !== 1) {
        return 'Please enter a valid phone number, for example +254 712 345 678.';
    }

    return null;
}

function validate_password(string $value): ?string
{
    $length = preg_match_all('/./us', $value);
    if ($length === false || $length < 12) {
        return 'Use a password of at least 12 characters.';
    }
    if (strlen($value) > 72) {
        return 'The password is too long (maximum 72 bytes).';
    }
    if (strpos($value, "\0") !== false) {
        return 'The password contains invalid characters.';
    }

    return null;
}

/**
 * A booking date must be today or later and a real calendar date.
 */
function validate_appointment_date(string $value): ?string
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();

    if ($date === false) {
        return 'Please choose a valid appointment date.';
    }
    if (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
        return 'Please choose a valid appointment date.';
    }
    if ($date->format('Y-m-d') !== $value) {
        return 'Please choose a valid appointment date.';
    }
    if ($value < today()) {
        return 'The appointment date cannot be in the past.';
    }

    return null;
}

function validate_appointment_time(string $value, ?string $date = null): ?string
{
    if (preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $value) !== 1) {
        return 'Please choose a valid appointment time.';
    }
    if ($value < OPENING_TIME || $value > CLOSING_TIME) {
        return 'Appointments are available between ' . OPENING_TIME . ' and ' . CLOSING_TIME . '.';
    }
    if ($date === today() && $value <= date('H:i')) {
        return 'Please choose a time later than now.';
    }

    return null;
}

function validate_reason(string $value): ?string
{
    if (preg_match('/^.{0,1000}$/us', $value) !== 1) {
        return 'The reason for the visit must be 1000 characters or fewer.';
    }

    return null;
}

function validate_money(mixed $value, string $field): ?string
{
    if (!is_numeric($value)) {
        return "The {$field} must be a number.";
    }
    $number = (float) $value;
    if (!is_finite($number)) {
        return "The {$field} must be a number.";
    }
    if ($number < 0) {
        return "The {$field} cannot be negative.";
    }
    if ($number > 999999999) {
        return "The {$field} is unrealistically large.";
    }

    return null;
}

/**
 * @param list<string> $allowed
 */
function validate_choice(string $value, array $allowed, string $field): ?string
{
    if (!in_array($value, $allowed, true)) {
        return "Please choose a valid {$field}.";
    }

    return null;
}

/**
 * Collect only the non-null messages so callers can test `$errors === []`.
 *
 * @param array<string, string|null> $results
 * @return array<string, string>
 */
function collect_errors(array $results): array
{
    $errors = [];
    foreach ($results as $field => $message) {
        if ($message !== null) {
            $errors[$field] = $message;
        }
    }

    return $errors;
}

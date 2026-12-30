<?php

declare(strict_types=1);

namespace App;

final class Validator
{
    private array $errors = [];

    public function errors(): array
    {
        return $this->errors;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function add(string $field, string $message): void
    {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = $message;
        }
    }

    public function required(string $field, mixed $value, string $label): void
    {
        if (trim((string) $value) === '') {
            $this->add($field, $label . ' is required.');
        }
    }

    public function email(string $field, string $value, string $label = 'Email'): void
    {
        if ($value === '') {
            $this->add($field, $label . ' is required.');
            return;
        }

        if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $this->add($field, 'Enter a valid email address.');
        }

        $this->maxLength($field, $value, 190, $label);
    }

    public function minLength(string $field, string $value, int $min, string $label): void
    {
        if ($value !== '' && mb_strlen($value) < $min) {
            $this->add($field, $label . ' must be at least ' . $min . ' characters.');
        }
    }

    public function maxLength(string $field, string $value, int $max, string $label): void
    {
        if (mb_strlen($value) > $max) {
            $this->add($field, $label . ' must be ' . $max . ' characters or fewer.');
        }
    }

    public function in(string $field, string $value, array $allowed, string $label): void
    {
        if (!in_array($value, $allowed, true)) {
            $this->add($field, $label . ' is invalid.');
        }
    }

    public function regex(string $field, string $value, string $pattern, string $message): void
    {
        if ($value !== '' && !preg_match($pattern, $value)) {
            $this->add($field, $message);
        }
    }

    public function password(string $field, string $value, bool $required): void
    {
        if ($value === '') {
            if ($required) {
                $this->add($field, 'Password is required.');
            }
            return;
        }

        if (strlen($value) < 8) {
            $this->add($field, 'Password must be at least 8 characters.');
        } elseif (!preg_match('/[A-Za-z]/', $value) || !preg_match('/\d/', $value)) {
            $this->add($field, 'Password must include at least one letter and one number.');
        }
    }

    public function confirmed(string $field, string $value, string $confirmation, bool $required): void
    {
        if (!$required && $value === '' && $confirmation === '') {
            return;
        }

        if ($value !== $confirmation) {
            $this->add($field . '_confirmation', 'Password confirmation does not match.');
        }
    }

    public function image(string $field, ?array $file, bool $required): void
    {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE || $file === null) {
            if ($required) {
                $this->add($field, 'Please choose an image file.');
            }
            return;
        }

        if ($error !== UPLOAD_ERR_OK) {
            $this->add($field, 'Image upload failed.');
            return;
        }

        if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
            $this->add($field, 'Image must be 5 MB or smaller.');
        }
    }

    public function throwIfFailed(string $message = 'Please correct the highlighted fields.'): void
    {
        if ($this->fails()) {
            Response::error($message, 422, $this->errors);
        }
    }
}

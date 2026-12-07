<?php
declare(strict_types=1);

final class FirebaseAuthException extends RuntimeException
{
    private string $firebaseCode;

    public function __construct(string $firebaseCode, string $message = '')
    {
        $this->firebaseCode = $firebaseCode;
        parent::__construct($message !== '' ? $message : $firebaseCode);
    }

    public function firebaseCode(): string
    {
        return $this->firebaseCode;
    }
}

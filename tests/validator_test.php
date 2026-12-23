<?php

test('accepts valid email addresses', static function (): void {
    assertTrue(Validator::isValidEmail('test1234@example.com'));
    assertTrue(Validator::isValidEmail('test@example.com'));
});

test('rejects malformed email addresses', static function (): void {
    assertSame(false, Validator::isValidEmail('test.com'));
    assertSame(false, Validator::isValidEmail('@test.com'));
    assertSame(false, Validator::isValidEmail('test@com'));
    assertSame(false, Validator::isValidEmail('test'));
    assertSame(false, Validator::isValidEmail('test@.com'));
});

test('accepts valid usernames', static function (): void {
    assertTrue(Validator::isValidUsername('abc'));
    assertTrue(Validator::isValidUsername('test'));
    assertTrue(Validator::isValidUsername('user_01'));
    assertTrue(Validator::isValidUsername(str_repeat('a', 30)));
});

test('rejects invalid usernames', static function (): void {
    assertSame(false, Validator::isValidUsername('te'));
    assertSame(false, Validator::isValidUsername('te st'));
    assertSame(false, Validator::isValidUsername(str_repeat('a', 31)));
});

test('accepts valid passwords', static function (): void {
    assertTrue(Validator::isValidPassword('test1_Test/2'));
});

test('rejects passwords that fail a requirement', static function (): void {
    assertSame(false, Validator::isValidPassword('TestPassw01'));
    assertSame(false, Validator::isValidPassword('TESTPASSWORD1'));
    assertSame(false, Validator::isValidPassword('testpassword1'));
    assertSame(false, Validator::isValidPassword('TestPassword'));
});
<?php

class TestClass {
    public const ARR = [
        self::A,
        self::B,
    ];

    public const A = 'a';
    public const B = 'b';
}

var_dump(TestClass::ARR);

<?php

namespace App\Kafka;

enum KafkaTopic: string
{
    case Orders = 'orders';
    case Cart = 'cart';
    case Products = 'products';
    case Users = 'users';
}

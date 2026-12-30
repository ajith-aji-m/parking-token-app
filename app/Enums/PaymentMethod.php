<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Upi = 'upi';       // GPay / UPI at the gate
    case Online = 'online'; // paid from the token slip QR (later)
}

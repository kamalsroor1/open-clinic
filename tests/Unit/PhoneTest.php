<?php

namespace Tests\Unit;

use App\Support\ArabicText;
use App\Support\NationalId;
use App\Support\Phone;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    public function test_every_phone_format_normalizes_to_the_same_number(): void
    {
        foreach (['01099991234', '+201099991234', '00201099991234', '201099991234', '0109 999 1234', '0109-999-1234', '٠١٠٩٩٩٩١٢٣٤', '1099991234'] as $raw) {
            $this->assertSame('01099991234', Phone::normalize($raw), $raw);
        }
    }

    public function test_arabic_name_normalization_and_id_mask(): void
    {
        $this->assertSame(ArabicText::normalize('محمد أحمد علي'), ArabicText::normalize('محمّد احمد على'));
        $this->assertSame('29••••••••••12', NationalId::mask('29901019912312'));
    }
}

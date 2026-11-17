<?php

namespace App\Enums;

enum AttachmentCategory: string
{
    use Concerns\HasOptions;

    case Image = 'image';
    case Invoice = 'invoice';
    case Warranty = 'warranty';
    case SignedForm = 'signed_form';
    case DamagePhoto = 'damage_photo';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Image => 'Image',
            self::Invoice => 'Invoice',
            self::Warranty => 'Warranty',
            self::SignedForm => 'Signed Form',
            self::DamagePhoto => 'Damage Photo',
            self::Other => 'Other',
        };
    }
}

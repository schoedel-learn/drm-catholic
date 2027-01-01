<?php

namespace App\Support;

class FormFieldLabels
{
    /**
     * Canonical human-readable labels for standard directory fields used by forms & verification queue.
     *
     * @var array<string, string>
     */
    public const STANDARD = [
        'new_record' => 'New Record',
        'first_name' => 'First Name',
        'last_name' => 'Last Name',
        'name' => 'Organization Name',
        'phone' => 'Phone Number',
        'website' => 'Website URL',
        'address' => 'Address',
        'organization_id' => 'Parish / Organization',
        'role_definition_id' => 'Canonical Roles / Ministries',
    ];
}

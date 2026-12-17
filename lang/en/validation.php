<?php

declare(strict_types=1);

return [
    'custom' => [
        'consentAccepted' => ['accepted' => 'To book, consent to sharing your name and session time.'],
        'selectedSlotId' => ['required' => 'Choose a time for your session.'],
        'dob' => ['before' => 'Your date of birth must be before today.'],
        'started_on' => ['before_or_equal' => 'The start date cannot be in the future.'],
        'endsOn' => ['after_or_equal' => 'The end date cannot be before the start date.'],
        'email' => ['unique' => 'This email address is already in use.'],
        'password' => ['confirmed' => 'The passwords do not match.'],
        'items' => ['required' => 'Add at least one food.'],
        'rows' => ['required' => 'Add at least one exercise.'],
    ],
    'attributes' => [
        'items.*.grams' => 'weight in grams',
        'rows.*.minutes' => 'duration in minutes',
    ],
];

<?php

return [
    'procurement' => [
        'no-vendor' => 'There is no matching vendor to generate a purchase order for product ":product" (no vendor defined, minimum quantity not reached or dates not valid). Go to the product form and complete the list of vendors.',
    ],

    'order' => [
        'unpriced-lines'     => 'Fill in and save a price before confirming. No price on: :products',
        'no-products'        => 'Add at least one product before confirming.',
        'invalid-quantities' => 'Fill in and save a quantity above 0 before confirming. No valid quantity on: :products',
    ],
];

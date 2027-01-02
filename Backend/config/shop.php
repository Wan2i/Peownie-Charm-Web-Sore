<?php
return[
    'guest_user_id' => (int) env('GUEST_USER_ID'),
    'delivery_fees' => ['west' => 5.00, 'east' => 8.00],     // RM
    'east_states'   => ['Sabah', 'Sarawak', 'Labuan'],
    'states'        => ['Johor','Kedah','Kelantan','Melaka','Negeri Sembilan','Pahang','Perak','Perlis',
                        'Pulau Pinang','Sabah','Sarawak','Selangor','Terengganu','Kuala Lumpur','Putrajaya','Labuan'],
    
                        // where ToyyibPay sends the customer after paying (a frontend page)
    'return_url'    => env('PAYMENT_RETURN_URL', env('FRONTEND_URL', 'http://localhost:3000') . '/pages/order_confirmation.html'),
    
    'toyyibpay'     => [
        'base_url'      => env('TOYYIBPAY_BASE_URL', 'https://dev.toyyibpay.com'),
        'secret_key'    => env('TOYYIBPAY_SECRET_KEY'),
        'category_code' => env('TOYYIBPAY_CATEGORY_CODE'),
    ],

    'pending_expiry_minutes' => (int) env('PENDING_ORDER_EXPIRY_MINUTES', 30),    // minutes before pending order expires
];
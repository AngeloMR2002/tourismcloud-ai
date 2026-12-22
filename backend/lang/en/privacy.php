<?php

return [
    'page_title' => 'Privacy policy',
    'kicker' => 'Privacy',
    'title' => 'Privacy policy',
    'updated' => 'Last updated: December 19, 2026',
    'intro' => 'This policy explains what personal data TourismCloud AI collects when you use the platform, what it is used for and what rights you have over it.',
    'link' => 'Privacy policy',

    'controller_title' => 'Data controller',
    'controller_text' => 'TourismCloud AI is the controller of your personal data.',
    'contact' => 'For any question about your data, write to us at :email.',

    'collected_title' => 'Data we collect',
    'collected_items' => [
        'Account data: first name, last name, email address and password, which is stored encrypted.',
        'If you sign in with Google: only your name, your email address and your Google account identifier. We do not access your contacts, files or any other data in your Google account.',
        'Usage data: the itineraries, travel preferences, favorites and reviews you record and, if you are an operator or provider, the content you publish for your company.',
        'Technical data: your IP address and the details of each request in the server logs.',
    ],
    'cookies_text' => 'We only use necessary cookies: the session cookie, the cross-site request forgery (XSRF) protection cookie, the language preference cookie and, if you choose to stay signed in, the cookie that remembers you. We do not use advertising or analytics cookies.',

    'use_title' => 'How we use your data',
    'use_items' => [
        'To identify you and sign you in.',
        'To provide the platform features: catalog, itineraries, recommendations and itinerary proposals generated with artificial intelligence.',
        'To send you service emails, such as password recovery and travel calendar reminders.',
        'To keep the service secure: limit sign-in attempts and detect errors and abuse.',
    ],
    'use_no_sale' => 'We do not sell your data or use it for advertising.',

    'google_title' => 'Data received from Google',
    'google_text' => 'TourismCloud AI\'s use of information received from Google APIs adheres to the :policy, including the Limited Use requirements. We only use your name, email address and Google identifier to create your account and sign you in. We do not transfer them to third parties, except to the infrastructure providers listed in this policy to operate the service, and we do not use them for advertising.',
    'google_policy' => 'Google API Services User Data Policy',

    'processors_title' => 'Providers that process data on our behalf',
    'processors_items' => [
        'Google Cloud (United States): hosts the application, databases, files and logs.',
        'Google Maps: maps are loaded in your browser directly from Google, which receives your IP address.',
        'Google Gemini and OpenAI: generate itinerary proposals. They only receive the trip preferences and catalog data, never your name or email address.',
        'Gmail: sends the service emails.',
        'Mercado Pago: processes the payment of plan subscriptions. It receives the payment email you provide, the plan and the amount; you enter your card details directly in Mercado Pago and they never pass through TourismCloud AI.',
        'Amazon Web Services (United States): may host the artificial intelligence service, with the same data that Gemini and OpenAI receive.',
    ],
    'processors_transfer' => 'These providers may process data outside Peru, always to provide the service.',

    'retention_title' => 'How long we keep your data',
    'retention_items' => [
        'Account and usage data, while the account exists or until you request its deletion.',
        'The session, up to 2 hours of inactivity, unless you choose to stay signed in.',
        'Technical logs, up to 30 days.',
        'Database backups, up to 7 days.',
    ],

    'rights_title' => 'Your rights',
    'rights_text' => 'Under Peruvian Law No. 29733 on Personal Data Protection, you may request access to, rectification, cancellation of and objection to the processing of your data by writing to the contact email.',
    'rights_google' => 'You can also revoke TourismCloud AI\'s access to your Google account at any time from the :permissions.',
    'rights_google_link' => 'permissions settings of your Google account',

    'changes_title' => 'Changes to this policy',
    'changes_text' => 'If we change this policy, we will publish the new version on this page with its update date.',
];

<?php
namespace Oslo\Site;

/** The blocks of the home page: their fields, and the text and pictures the website came with. */
final class HomeBlocks
{
    /** type => [name, fields: key => [label, kind, columns of a list]] */
    public const TYPES = [
        'home_hero' => ['Hero', ['eyebrow' => ['Small line above', 'line'], 'heading' => ['Headline', 'line'], 'text' => ['Text', 'line'], 'image' => ['Main picture', 'image'], 'alt' => ['Picture description', 'line'],
            'float1' => ['Floating picture 1', 'image'], 'float2' => ['Floating picture 2', 'image'], 'float3' => ['Floating picture 3', 'image'], 'chips' => ['Buttons (label | address)', 'list', ['line', 'link']]]],
        'home_strip' => ['Highlights strip', ['words' => ['Highlights', 'list', ['line']]]],
        'home_who' => ['Who we supply', ['eyebrow' => ['Small line above', 'line'], 'heading' => ['Heading', 'line'], 'cards' => ['Cards (title | text | address)', 'list', ['line', 'line', 'link']]]],
        'home_about' => ['About', ['heading' => ['Heading', 'line'], 'button' => ['Button label', 'line'], 'url' => ['Button address', 'link'], 'title1' => ['First title', 'line'], 'text1' => ['First text', 'multi'], 'title2' => ['Second title', 'line'], 'text2' => ['Second text', 'multi']]],
        'home_brands' => ['Brands', ['heading' => ['Heading', 'line'], 'logos' => ['Logos (picture | name | size such as 121x30)', 'list', ['image', 'line', 'line']]]],
        'home_categories' => ['Categories', ['heading' => ['Heading', 'line'], 'button' => ['Button label', 'line'], 'url' => ['Button address', 'link']]],
        'home_new' => ['New products', ['heading' => ['Heading', 'line'], 'button' => ['Button label', 'line'], 'url' => ['Button address', 'link']]],
        'home_promos' => ['Promo boxes', ['a_heading' => ['Box 1: heading', 'line'], 'a_text' => ['Box 1: text', 'line'], 'a_button' => ['Box 1: button label', 'line'], 'a_url' => ['Box 1: button address', 'link'], 'a_image' => ['Box 1: picture', 'image'], 'a_alt' => ['Box 1: picture description', 'line'],
            'b_heading' => ['Box 2: heading', 'line'], 'b_text' => ['Box 2: text', 'line'], 'b_button' => ['Box 2: button label', 'line'], 'b_url' => ['Box 2: button address', 'link'], 'b_image' => ['Box 2: picture', 'image'], 'b_alt' => ['Box 2: picture description', 'line']]],
        'home_certs' => ['Certifications', ['heading' => ['Heading', 'line'], 'items' => ['Certificates (picture | description | title | text | size such as 93x108)', 'list', ['image', 'line', 'line', 'line', 'line']]]],
        'home_solutions' => ['Solutions', ['heading' => ['Heading', 'line'], 'pills' => ['Buttons (label | address)', 'list', ['line', 'link']]]],
        'home_faq' => ['Questions', ['heading' => ['Heading', 'line'], 'button' => ['Button label', 'line'], 'url' => ['Button address', 'link'], 'items' => ['Questions (question | answer)', 'list', ['line', 'line']]]],
    ];

    public const DEFAULTS = [
        'home_hero' => ['eyebrow' => 'Since 2011 · Doha, Qatar', 'heading' => 'Packaging that performs. Priced by the carton.', 'text' => 'Cups, boxes and bags for kitchens across Qatar.',
            'image' => '/assets/img/doop/nqvEINW3Aa.jpg', 'alt' => 'Kraft cups, bag and boxes', 'float1' => '/assets/img/doop/s42i_1wWn0.webp', 'float2' => '/assets/img/doop/YwEEE2h7Sj.webp', 'float3' => '/assets/img/doop/At8aE0gtmS.webp',
            'chips' => "Cafés & Coffee | /industries/cafes.html\nTakeaway & Restaurants | /industries/restaurants.html\nHotels & Caterers | /industries/hotels.html"],
        'home_strip' => ['words' => "Quality\nReliability\nCustom packaging\nEco bagasse\nDelivered in 48 hours\nISO certified\nPay by LPO"],
        'home_who' => ['eyebrow' => 'Who we supply', 'heading' => 'Packaging for every kitchen in Qatar',
            'cards' => "Cafés & Coffee | Cups, lids, sleeves and stirrers. | /industries/cafes.html\nTakeaway & Restaurants | Boxes, containers and bags. | /industries/restaurants.html\nHotels & Caterers | Napkins, cutlery and trays in bulk. | /industries/hotels.html"],
        'home_about' => ['heading' => 'Committed to quality, always improving', 'button' => 'About us →', 'url' => '/about.html',
            'title1' => 'Our vision', 'text1' => 'To be a key player in complete disposable food packaging solutions for food service and household consumers.',
            'title2' => 'Our principles', 'text2' => 'Built on quality, reliability and value: best-in-class products, stock that is always available and competitive prices.'],
        'home_brands' => ['heading' => 'Shop by brand', 'logos' => "/assets/img/doop/6RqJn4_sEC.svg | oslopack | 121x30\n/assets/img/doop/8s6YI1_F_l.svg | safepack | 148x26\n/assets/img/doop/MxIE1RpbLZ.svg | oslo fresh | 93x32\n/assets/img/doop/s7Pjepv1dB.svg | oslo soft | 82x40"],
        'home_categories' => ['heading' => 'Shop by category', 'button' => 'All products →', 'url' => '/products.html'],
        'home_new' => ['heading' => 'New products', 'button' => 'Shop now →', 'url' => '/products.html'],
        'home_promos' => ['a_heading' => 'Custom printed bags and cups', 'a_text' => 'From 500 pieces.', 'a_button' => 'Start customising →', 'a_url' => '/request-for-quote.html', 'a_image' => '/assets/img/doop/UxehFNMs44.webp', 'a_alt' => 'Printed paper lunch box',
            'b_heading' => 'Contract pricing for regular orders', 'b_text' => 'Fixed prices and monthly delivery.', 'b_button' => 'Talk to sales →', 'b_url' => '/contact.html', 'b_image' => '/assets/img/doop/hT7ZT9JHAJ.webp', 'b_alt' => 'Printed paper hamburger box'],
        'home_certs' => ['heading' => 'Certifications', 'items' => "/assets/img/iso-9001-badge.webp | QA Certification Services, ISO 9001:2015 | ISO 9001:2015 | Quality management | 93x108\n/assets/img/doop/NPsCQDAIJC.svg | IAS accredited, ISO 22000:2018 | ISO 22000:2018 | Food safety management | 42x65"],
        'home_solutions' => ['heading' => 'The complete solutions for food packaging', 'pills' => "Eco bagasse | /products.html\nKraft products | /products.html\nPaper cups | /products.html\nMicrowavable | /products.html\nAluminium | /products.html"],
        'home_faq' => ['heading' => 'Frequently asked questions', 'button' => 'View all →', 'url' => '/faqs.html',
            'items' => "What types of packaging do you offer? | Eco bagasse, kraft, microwavable and aluminium containers, paper cups, plastic and clear cups, wraps, paper bags, tissues, gloves and cleaning materials.\nDo you deliver across Qatar? | Yes. Delivery within 48 hours across Doha. See our delivery areas.\nHow do I place an order? | Add products to your request list and send it as a quote. We reply the same working day.\nDo you offer custom printing? | Yes. Custom logo print starts at 500 pieces.\nDo you offer sustainable packaging options? | Yes. Eco bagasse and kraft ranges are available."],
    ];
}

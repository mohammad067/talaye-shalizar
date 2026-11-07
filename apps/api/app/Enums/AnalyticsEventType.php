<?php

namespace App\Enums;

enum AnalyticsEventType: string
{
    case PageView = 'page_view';
    case ProductView = 'product_view';
    case Search = 'search';
    case AddToWishlist = 'add_to_wishlist';
    case RemoveFromWishlist = 'remove_from_wishlist';
    case AddToCart = 'add_to_cart';
    case RemoveFromCart = 'remove_from_cart';
    case CheckoutStarted = 'checkout_started';
    case CheckoutFailed = 'checkout_failed';
    case OrderCreated = 'order_created';
    case PaymentSuccess = 'payment_success';
    case PageNotFound = 'page_not_found';
    case JavascriptError = 'javascript_error';
    case RageClick = 'rage_click';
}

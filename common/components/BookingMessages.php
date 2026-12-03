<?php

namespace common\components;

use backend\models\BookingHeader;

/**
 * WhatsApp / copy texts sent for a booking. Shared by the backend booking screens and the staff app.
 */
class BookingMessages
{
  public static function invoiceUrl(BookingHeader $booking)
  {
    return "https://thesoyara.com/inv?" . $booking->encryted_id;
  }

  public static function invoice(BookingHeader $booking)
  {
    $customer = $booking->customer;
    $message = "Thanks " . $customer->name . " for shopping with Soyara Rental Couture. Your order of Rs." . round($booking->net_value) . " Booked.\n For invoice please check " . self::invoiceUrl($booking) . " ";
    $message .= "\nPaid-Rs." . round($booking->paid_amount) . "\n **Pickup date:** " . date_format(date_create($booking->pickup_date), 'd-m-y') . "\n **Return date:** " . date_format(date_create($booking->return_date), 'd-m-y') . "\nNote: -Please Check Pick and Return Date \n-Please Return on given date or you will be charged extra per day.\n\n **PLEASE SAVE THIS NUMBER TO VIEW INVOICE**";
    return $message;
  }

  public static function readyForPickup()
  {
    return "Your outfits are packed and ready for pickup. Please collect them before 7:30 PM.";
  }

  public static function returnReminder()
  {
    return "Please return item before 7.30 PM to avoid late charges";
  }

  public static function depositReturn(BookingHeader $booking)
  {
    $customer = $booking->customer;
    $number = ($booking->gpay_number == "") ? $customer->contact_nos : $booking->gpay_number;
    $amount = $booking->deposite_amount - ($booking->other_charges + $booking->refunded);
    return $customer->name . "\n" . $number . "\n" . $amount;
  }
}

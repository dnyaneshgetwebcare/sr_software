<?php

namespace backend\components;

use backend\models\BookingItem;
use DateTime;
use yii\base\Component;
use yii\db\Expression;

class HelperComponent extends Component
{
  public function checkBooking($product_id, $pickup_date, $return_date, $booking_id = null, $pickup_buffer = 0, $return_buffer = 0)
  {
    $pickup_buffer = max(0, (int)$pickup_buffer);
    $return_buffer = max(0, (int)$return_buffer);
    $pickup_date = (new DateTime($pickup_date))->modify("-{$pickup_buffer} day")->format('Y-m-d');
    $return_date = (new DateTime($return_date))->modify("+{$return_buffer} day")->format('Y-m-d');

    $blocked_pickup = 'DATE_SUB(booking_item.pickup_date, INTERVAL IFNULL(bh.pickup_buffer_days, 0) DAY)';
    $blocked_return = 'DATE_ADD(booking_item.return_date, INTERVAL IFNULL(bh.return_buffer_days, 0) DAY)';

    $where_booking = ($booking_id == null) ? 1 : ['!=', 'booking_item.booking_id', $booking_id];
    $booking_items = BookingItem::find()
      ->select([
        'booking_item.item_id', 'booking_item.booking_id', 'booking_item.product_id', 'booking_item.item_no', 'booking_item.description',
        'booking_item.pickup_date', 'booking_item.return_date',
        'blocked_pickup' => new Expression($blocked_pickup),
        'blocked_return' => new Expression($blocked_return),
      ])
      ->leftJoin('booking_header bh', 'bh.booking_id = booking_item.booking_id')
      ->where(['booking_item.product_id' => $product_id])
      ->andWhere(
        "$blocked_pickup <= :new_return AND $blocked_return >= :new_pickup",
        [':new_return' => $return_date, ':new_pickup' => $pickup_date]
      )
      ->andWhere(['booking_item.item_status' => ['Booked', 'Picked']])
      ->andWhere($where_booking)
      ->orderBy(['booking_item.pickup_date' => SORT_ASC])
      ->asArray()->all();
    //
    $flag = 0;
    $message = "";
    // print_r($booking_items);die;
    $multi_items = [];
    $warning_items = [];
    if ($booking_items != null || sizeOf($booking_items)) {
      $flag = 1;
      $message = "Booking for Items exist. Booking Dates: ";
      //print_r($booking_items);
      foreach ($booking_items as $booking_item) {
        if (is_array($product_id)) {
          $multi_items[$booking_item['product_id']][] = $this->bookingDatesLabel($booking_item);
        } else {
          $message .= " [" . $this->bookingDatesLabel($booking_item, false) . "] Item Name :: {$booking_item['description']} ";
        }
      }
    }
    if (is_array($product_id)) {
      $pickup_date_temp = new DateTime($pickup_date);
      $pickup_date_temp->modify('-1 day');
      $fromdate = $pickup_date_temp->format('Y-m-d');
      $return_date_temp = new DateTime($return_date);
      $return_date_temp->modify('+1 day');
      $todate = $return_date_temp->format('Y-m-d');
      $booking_itm = BookingItem::find()
        ->select([
          'booking_item.product_id', 'booking_item.pickup_date', 'booking_item.return_date',
          'blocked_pickup' => new Expression($blocked_pickup),
          'blocked_return' => new Expression($blocked_return),
        ])
        ->leftJoin('item_master', 'booking_item.product_id = item_master.id')
        ->leftJoin('booking_header bh', 'bh.booking_id = booking_item.booking_id')
        ->where(['>', 'item_master.dry_cleaning_treshold', 0])
        ->andWhere(['booking_item.product_id' => $product_id])
        ->andWhere($where_booking)
        ->andWhere([
          'or',
          "$blocked_return BETWEEN DATE_SUB(:w_pickup, INTERVAL item_master.dry_cleaning_treshold DAY) AND :w_from",
          "$blocked_pickup BETWEEN :w_to AND DATE_ADD(:w_return, INTERVAL item_master.dry_cleaning_treshold DAY)",
        ])
        ->addParams([':w_pickup' => $pickup_date, ':w_from' => $fromdate, ':w_to' => $todate, ':w_return' => $return_date])
        ->orderBy(['booking_item.pickup_date' => SORT_ASC])
        ->asArray()->all();
      foreach ($booking_itm as $book_item) {
        if (!isset($multi_items[$book_item['product_id']])) {
          $warning_items[$book_item['product_id']][] = $this->bookingDatesLabel($book_item);
        }

      }

    }
    //return array('status'=>$flag,'errors'=>array($message));


    return array('flag' => $flag, 'errors' => array($message), 'multi_items' => $multi_items, 'warning' => $warning_items);
  }

  private function bookingDatesLabel($row, $html = true)
  {
    $label = $this->dateFormat($row['pickup_date'], 'd-m-Y') . " -> " . $this->dateFormat($row['return_date'], 'd-m-Y');
    $early = $row['blocked_pickup'] != $row['pickup_date'];
    $late = $row['blocked_return'] != $row['return_date'];
    if ($early && $late) {
      $buffer = "Buffer: " . $this->dateFormat($row['blocked_pickup'], 'd-m-Y') . " -> " . $this->dateFormat($row['blocked_return'], 'd-m-Y');
    } elseif ($early) {
      $buffer = "Early Pick: " . $this->dateFormat($row['blocked_pickup'], 'd-m-Y');
    } elseif ($late) {
      $buffer = "Late Return: " . $this->dateFormat($row['blocked_return'], 'd-m-Y');
    } else {
      return $label;
    }
    return $label . ($html ? "<br><small>($buffer)</small>" : " ($buffer)");
  }

  public function dateFormat($request_date, $req_format = null)
  {
    $req_format = ($req_format == null) ? 'Y-m-d' : $req_format;
    return ($request_date != '') ? date($req_format, strtotime($request_date)) : '';
  }

  public function getImageurl($images)
  {
    return \common\components\ImageHelper::url($images);
  }

  public function getThumburl($images)
  {
    return \common\components\ImageHelper::thumbUrl($images);
  }
}
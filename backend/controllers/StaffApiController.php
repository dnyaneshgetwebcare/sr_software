<?php

namespace backend\controllers;

use backend\models\BookingHeader;
use common\components\BookingMessages;
use common\components\PackingAuthTrait;
use Yii;
use yii\db\Expression;
use yii\filters\Cors;
use yii\web\Response;
use yii\web\UnauthorizedHttpException;

/**
 * JSON API for the Soyara staff React app (soyara_staff_app).
 * Uses the same rotating PIN and token as the packing app.
 */
class StaffApiController extends \yii\web\Controller
{
    use PackingAuthTrait;

    public function behaviors()
    {
        $behaviors = parent::behaviors();
        $behaviors['corsFilter'] = [
            'class' => Cors::class,
            'cors' => [
                'Origin' => ['http://localhost', 'http://localhost:3000', 'http://localhost:5174', 'http://localhost:5175', 'https://thesoyara.com'],
                'Access-Control-Request-Method' => ['GET', 'POST', 'OPTIONS'],
                'Access-Control-Allow-Credentials' => true,
                'Access-Control-Allow-Headers' => ['Authorization', 'Content-Type', 'X-Requested-With', 'X-Packing-Token'],
            ],
        ];
        return $behaviors;
    }

    public function beforeAction($action)
    {
        $this->enableCsrfValidation = false;
        Yii::$app->response->format = Response::FORMAT_JSON;
        if (!parent::beforeAction($action)) {
            return false;
        }
        if ($action->id !== 'login' && !$this->packingTokenValid($this->packingRequestToken())) {
            throw new UnauthorizedHttpException('Session expired. Please enter the code again.');
        }
        return true;
    }

    public function actionLogin()
    {
        return $this->packingLogin();
    }

    public function actionRecentBookings()
    {
        
        $minutes = max(1, (int)(Yii::$app->params['staffRecentBookingMinutes'] ?? 60));

        $bookings = BookingHeader::find()
            ->with('customer')
            ->where(['>=', 'created_on', new Expression('NOW() - INTERVAL :minutes MINUTE', [':minutes' => $minutes])])
            ->andWhere(['or', ['status' => null], ['<>', 'status', 'Cancelled']])
            ->orderBy(['created_on' => SORT_DESC, 'booking_id' => SORT_DESC])
            ->all();

        return ['flag' => true, 'window_minutes' => $minutes, 'bookings' => $this->bookingRows($bookings)];
    }

    /**
     * Same condition as "Return Deposite Pending" on the backend dashboard (SiteController::actionIndex).
     */
    public function actionPendingDeposits()
    {
        $bookings = BookingHeader::find()
            ->with('customer')
            ->where(['order_status' => 'Open', 'status' => 'Returned', 'payment_status' => 1])
            ->orderBy(['return_date' => SORT_ASC, 'booking_id' => SORT_ASC])
            ->all();

        return ['flag' => true, 'bookings' => $this->bookingRows($bookings)];
    }

    /**
     * @param BookingHeader[] $bookings
     */
    protected function bookingRows(array $bookings)
    {
        $rows = [];
        foreach ($bookings as $booking) {
            $customer = $booking->customer;
            if ($customer === null) {
                continue;
            }
            $status = (string)$booking->status;
            $rows[] = [
                'booking_id' => (int)$booking->booking_id,
                'customer_name' => (string)$customer->name,
                'contact_nos' => (string)$customer->contact_nos,
                'phone_e164' => $this->phoneWithCountryCode((string)$customer->contact_nos),
                'pickup_date' => $booking->pickup_date ? date('Y-m-d', strtotime($booking->pickup_date)) : null,
                'return_date' => $booking->return_date ? date('Y-m-d', strtotime($booking->return_date)) : null,
                'status' => $status,
                'created_on' => $booking->created_on ? (string)$booking->created_on : null,
                'can_ready_pickup' => $status === 'Booked',
                'can_return_reminder' => $status === 'Picked',
                'messages' => [
                    'invoice' => BookingMessages::invoice($booking),
                    'ready' => BookingMessages::readyForPickup(),
                    'reminder' => BookingMessages::returnReminder(),
                    'deposit_copy' => BookingMessages::depositReturn($booking),
                ],
            ];
        }
        return $rows;
    }

    protected function phoneWithCountryCode($contact_nos)
    {
        $digits = preg_replace('/\D+/', '', $contact_nos);
        if ($digits === '') {
            return '';
        }
        return (strlen($digits) === 10) ? '91' . $digits : $digits;
    }
}

<?php

namespace backend\controllers;

use app\models\ItemMasterImg;
use backend\models\BookingItem;
use backend\models\CategoryMaster;
use backend\models\ItemMaster;
use backend\models\TypeMaster;
use common\components\ImageHelper;
use common\components\PackingCode;
use Yii;
use yii\db\Expression;
use yii\db\Query;
use yii\filters\Cors;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use yii\web\UnauthorizedHttpException;

class ApiController extends \yii\web\Controller
{
    const PACKING_MAX_FAILED_LOGINS = 5;
    const PACKING_LOCK_SECONDS = 600;

    public function behaviors()
    {
        $behaviors = parent::behaviors();

        // CORS Filter
        $behaviors['corsFilter'] = [
            'class' => Cors::class,
            'cors' => [
                'Origin' => ['http://localhost','http://localhost:3000', 'http://localhost:5174', 'https://thesoyara.com'], // Allow all domains
                'Access-Control-Request-Method' => ['GET', 'POST', 'PUT', 'DELETE', 'OPTIONS'], // Allowed methods
                'Access-Control-Allow-Credentials' => true, // Allow credentials (cookies, auth)
                'Access-Control-Allow-Headers' => ['Authorization', 'Content-Type', 'X-Requested-With', 'X-Packing-Token'],
            ],
        ];

        return $behaviors;
    }

    public function beforeAction($action)
    {
        $is_packing = strpos($action->id, 'packing-') === 0;
        if ($is_packing) {
            $this->enableCsrfValidation = false;
            Yii::$app->response->format = Response::FORMAT_JSON;
        }
        if (!parent::beforeAction($action)) {
            return false;
        }
        if ($is_packing && $action->id !== 'packing-login' && !$this->packingTokenValid($this->packingRequestToken())) {
            throw new UnauthorizedHttpException('Session expired. Please enter the code again.');
        }
        return true;
    }

    public function actionIndex()
    {
        return $this->render('index');
    }

    public function actionItemList()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $type = isset($_GET['type'])?$_GET['type'] : '';
        $category = isset($_GET['category'])?$_GET['category'] : '';
        $page_limt = isset($_GET['page_limit'])?$_GET['page_limit'] : 20;
        $page_nos = isset($_GET['page_nos'])?$_GET['page_nos'] : 1;
        $occation = isset($_GET['display_cat'])?$_GET['display_cat'] : "";
        $offset = ($page_limt * $page_nos) -$page_limt;
        if($type != ""){
          $type = explode(",",$type);
        }
        $query_item = ItemMaster::find()->select(['item_master.id', 'item_master.name', 'item_master.details',  'type_id',
          'type_master.name as type_name', 'item_master.category_id', 'category_master.name as category_name', 'rent_amount', 'colour_cat', 'color_master.name as color_name', 'images', 'size'])
            ->leftJoin('type_master','type_master.id = item_master.type_id')
            ->leftJoin('category_master',
                'item_master.category_id = category_master.id')
            ->leftJoin('color_master', 'colour_cat = color_master.id');
        if($occation!=""){
          $query_item->andWhere(new Expression("FIND_IN_SET(:value, display_type)"))
          ->addParams([':value' => $occation]);
        }
        $query_item->andFilterWhere(['item_master.category_id' => $category, 'type_id'=> $type]);
       $item_master = $query_item->andWhere(['scrab_status' =>
                'No' , 'delete_status' => 0 , 'skip_website' =>
                0])->limit($page_limt)->offset($offset)->asArray()->all();
        $item_master = $this->withThumbUrls($item_master);
        $image_def_path = ImageHelper::baseUrl(true) . '/uploads/';
        $no_image_path = ImageHelper::url('', true);

        return array("item_master" => $item_master,'no_image_path' => $no_image_path, 'image_def_path' =>
            $image_def_path );

    }
    public function actionItemDetails()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        $item_id = isset($_GET['item_id'])?$_GET['item_id'] : "";

        $query_item = ItemMaster::find()->select(['item_master.id', 'item_master.name', 'item_master.details',  'type_id',
          'type_master.name as type_name', 'item_master.category_id', 'category_master.name as category_name', 'rent_amount', 'colour_cat', 'color_master.name as color_name', 'images', 'size'])
            ->leftJoin('type_master','type_master.id = item_master.type_id')
            ->leftJoin('category_master',
                'item_master.category_id = category_master.id')
            ->leftJoin('color_master', 'colour_cat = color_master.id');
        $query_item->andFilterWhere(['item_master.id' => $item_id]);
       $item_master = $query_item->andWhere(['scrab_status' =>
                'No' , 'delete_status' => 0 , 'skip_website' =>
                0])->asArray()->all();
       $image_list = ItemMasterImg::find()->where(['id'=> $item_id, 'status'=> 1])->orderBy(['default_image' => SORT_DESC])
         ->asArray()->all();
        $item_master = $this->withThumbUrls($item_master);
        $image_def_path = ImageHelper::baseUrl(true) . '/uploads/';
        $no_image_path = ImageHelper::url('', true);

        return array("item_master" => $item_master,'no_image_path' => $no_image_path, 'image_def_path' =>
            $image_def_path ,"image_list" => $image_list );

    }
    protected function withThumbUrls(array $rows)
    {
        foreach ($rows as &$row) {
            $row['thumb_url'] = ImageHelper::thumbUrl($row['images'], true);
        }
        return $rows;
    }

    public function actionTypeList()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $type = isset($_GET['type'])?$_GET['type'] : '';
        $category_id = isset($_GET['category_id'])?$_GET['category_id'] : '';

        $type_master = TypeMaster::find()->andFilterWhere(['id' => $type, 'category_id' =>$category_id])->andWhere(['dispaly_main_site'
        =>
            '1' ]) ->asArray()->all();
        return $type_master;

    }

    public function actionCategoryList()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;

        $category_id = isset($_GET['category_id'])?$_GET['category_id'] : '';

        $category_master = CategoryMaster::find()->andFilterWhere(['id' => $category_id])->asArray()->all();
        return $category_master;

    }
    public function actionImageView($filename)
    {
        // Secure folder where images are stored
        $filePath = Yii::getAlias('@web/uploads/2/') . $filename;
//echo $filePath;die;
        // Check if the file exists
        if (!file_exists($filePath)) {
            throw new NotFoundHttpException("Image not found.");
        }

        // Optional: Check if the user is authenticated
        if (Yii::$app->user->isGuest) {
            throw new NotFoundHttpException("You are not authorized to view this image.");
        }

        // Serve the image securely
        Yii::$app->response->format = Response::FORMAT_RAW;
        Yii::$app->response->headers->add('Content-Type', mime_content_type($filePath));
        return file_get_contents($filePath);
    }
    public function actionGetCategory()
    {

    }

    /* ---------------------------- Packing app ---------------------------- */

    public function actionPackingLogin()
    {
        $request = Yii::$app->request;
        $response = Yii::$app->response;
        if (!$request->isPost) {
            $response->statusCode = 405;
            return ['flag' => false, 'error' => 'Method not allowed'];
        }

        $cache_key = 'packing_login_fail_' . $request->userIP;
        $failed = (int)Yii::$app->cache->get($cache_key);
        if ($failed >= self::PACKING_MAX_FAILED_LOGINS) {
            $response->statusCode = 429;
            return ['flag' => false, 'error' => 'Too many attempts. Try again in 10 minutes.'];
        }

        if (empty(Yii::$app->params['packingAppSecret'])) {
            $response->statusCode = 503;
            return ['flag' => false, 'error' => 'Packing app is not configured on the server'];
        }

        $body = $this->packingJsonBody();
        $code = isset($body['code']) ? (string)$body['code'] : (string)$request->post('code', '');

        if (!PackingCode::matches($code)) {
            Yii::$app->cache->set($cache_key, $failed + 1, self::PACKING_LOCK_SECONDS);
            $response->statusCode = 401;
            return ['flag' => false, 'error' => 'Wrong code'];
        }

        Yii::$app->cache->delete($cache_key);
        $expires_at = time() + (int)(Yii::$app->params['packingTokenTtl'] ?? 43200);
        return ['flag' => true, 'token' => $this->packingMakeToken($expires_at), 'expires_at' => $expires_at];
    }

    public function actionPackingCustomerSearch($q = '')
    {
        $q = trim($q);
        if (mb_strlen($q) < 3) {
            return [];
        }
        return (new Query())->select(['id', 'name AS text'])
            ->from('customer_master')
            ->where(['like', 'name', $q])
            ->orderBy(['name' => SORT_ASC])
            ->limit(20)
            ->all();
    }

    public function actionPackingBookingSearch($q = '')
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        return (new Query())->select(['booking_id AS id', 'booking_id AS text'])
            ->from('booking_item')
            ->where(['like', 'booking_id', $q])
            ->andWhere(['item_status' => 'Booked'])
            ->groupBy(['booking_id'])
            ->limit(20)
            ->all();
    }

    public function actionPackingItems($pickup_date = '', $customer_ids = '', $booking_ids = '')
    {
        $customer_ids = $this->packingCsvToInts($customer_ids);
        $booking_ids = $this->packingCsvToInts($booking_ids);
        $pickup_date = trim($pickup_date);
        if ($pickup_date !== '') {
            $parsed = \DateTime::createFromFormat('Y-m-d', $pickup_date);
            if (!$parsed || $parsed->format('Y-m-d') !== $pickup_date) {
                Yii::$app->response->statusCode = 422;
                return ['flag' => false, 'error' => 'Invalid pickup date'];
            }
        }
        if ($pickup_date === '' && !$customer_ids && !$booking_ids) {
            Yii::$app->response->statusCode = 422;
            return ['flag' => false, 'error' => 'Please apply a filter'];
        }

        $booking_query = BookingItem::find()->select(['booking_header.booking_id', 'booking_header.customer_id', 'booking_header.pickup_date', 'booking_header.pickup_buffer_days', 'booking_header.remark', 'customer_master.name as customer_name', 'item_master.name as description', 'booking_item.item_no', 'note', 'images'])
            ->leftJoin('booking_header', 'booking_header.booking_id= booking_item.booking_id')
            ->leftJoin('customer_master', 'customer_master.id = booking_header.customer_id')
            ->leftJoin('item_master', 'item_master.id = booking_item.product_id')
            ->where(['booking_item.item_status' => 'Booked', 'booking_header.order_status' => 'Open', 'booking_item.packing_status' => 'Unpacked'])
            ->andFilterWhere(['booking_header.booking_id' => $booking_ids ?: null, 'booking_header.customer_id' => $customer_ids ?: null]);
        if ($pickup_date !== '') {
            $booking_query->andWhere(
                'DATE_SUB(booking_header.pickup_date, INTERVAL booking_header.pickup_buffer_days DAY) = :pickup',
                [':pickup' => $pickup_date]
            );
        }
        $rows = $booking_query
            ->orderBy(['customer_master.name' => SORT_ASC, 'booking_header.pickup_date' => SORT_ASC, 'booking_header.booking_id' => SORT_ASC, 'booking_item.item_no' => SORT_ASC])
            ->createCommand()->queryAll();

        $groups = [];
        foreach ($rows as $row) {
            $customer_key = (string)$row['customer_id'];
            if (!isset($groups[$customer_key])) {
                $groups[$customer_key] = [
                    'customer_id' => (int)$row['customer_id'],
                    'customer_name' => (string)$row['customer_name'],
                    'bookings' => [],
                ];
            }
            $booking_key = (string)$row['booking_id'];
            if (!isset($groups[$customer_key]['bookings'][$booking_key])) {
                $buffer_days = (int)$row['pickup_buffer_days'];
                $groups[$customer_key]['bookings'][$booking_key] = [
                    'booking_id' => (int)$row['booking_id'],
                    'pickup_date' => $row['pickup_date'] ? date('Y-m-d', strtotime($row['pickup_date'])) : null,
                    'pickup_buffer_days' => $buffer_days,
                    'early_date' => ($buffer_days > 0 && $row['pickup_date'])
                        ? date('Y-m-d', strtotime($row['pickup_date'] . ' -' . $buffer_days . ' day'))
                        : null,
                    'remark' => (string)$row['remark'],
                    'items' => [],
                ];
            }
            $groups[$customer_key]['bookings'][$booking_key]['items'][] = [
                'item_no' => (int)$row['item_no'],
                'description' => (string)$row['description'],
                'note' => (string)$row['note'],
                'image_url' => ImageHelper::url((string)$row['images'], true),
                'thumb_url' => ImageHelper::thumbUrl((string)$row['images'], true),
            ];
        }
        foreach ($groups as &$group) {
            $group['bookings'] = array_values($group['bookings']);
        }
        unset($group);

        return ['flag' => true, 'groups' => array_values($groups)];
    }

    public function actionPackingMark()
    {
        if (!Yii::$app->request->isPost) {
            Yii::$app->response->statusCode = 405;
            return ['flag' => false, 'error' => 'Method not allowed'];
        }
        $body = $this->packingJsonBody();
        $bookings = $this->packingCsvToInts(isset($body['bookings']) ? $body['bookings'] : []);
        $items = (isset($body['items']) && is_array($body['items'])) ? $body['items'] : [];
        if (!$bookings && !$items) {
            Yii::$app->response->statusCode = 422;
            return ['flag' => false, 'error' => 'Please select items for packing'];
        }

        $updated = 0;
        $transaction = Yii::$app->db->beginTransaction();
        try {
            if ($bookings) {
                $updated += BookingItem::updateAll(['packing_status' => 'Packed'], ['booking_id' => $bookings, 'packing_status' => 'Unpacked']);
            }
            foreach ($items as $booking_id => $item_nos) {
                $booking_id = (int)$booking_id;
                $item_nos = $this->packingCsvToInts($item_nos);
                if ($booking_id <= 0 || !$item_nos || in_array($booking_id, $bookings, true)) {
                    continue;
                }
                $updated += BookingItem::updateAll(['packing_status' => 'Packed'], ['booking_id' => $booking_id, 'item_no' => $item_nos, 'packing_status' => 'Unpacked']);
            }
            $transaction->commit();
        } catch (\Throwable $e) {
            $transaction->rollBack();
            Yii::error($e->getMessage(), __METHOD__);
            Yii::$app->response->statusCode = 500;
            return ['flag' => false, 'error' => 'Could not update packing status'];
        }

        return ['flag' => true, 'updated' => $updated];
    }

    protected function packingMakeToken($expires_at)
    {
        $payload = (string)$expires_at;
        return base64_encode($payload) . '.' . hash_hmac('sha256', $payload, (string)Yii::$app->params['packingAppSecret']);
    }

    protected function packingTokenValid($token)
    {
        if (!is_string($token) || strpos($token, '.') === false) {
            return false;
        }
        list($encoded, $signature) = explode('.', $token, 2);
        $payload = base64_decode($encoded, true);
        if ($payload === false || !ctype_digit($payload)) {
            return false;
        }
        $secret = (string)(Yii::$app->params['packingAppSecret'] ?? '');
        if ($secret === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $payload, $secret);
        return hash_equals($expected, $signature) && (int)$payload > time();
    }

    protected function packingRequestToken()
    {
        $headers = Yii::$app->request->headers;
        // Some Apache/FastCGI setups strip Authorization, so a custom header is accepted too.
        $token = $headers->get('X-Packing-Token');
        if ($token) {
            return $token;
        }
        $auth = (string)$headers->get('Authorization');
        return (stripos($auth, 'Bearer ') === 0) ? trim(substr($auth, 7)) : null;
    }

    protected function packingJsonBody()
    {
        $data = json_decode((string)Yii::$app->request->rawBody, true);
        return is_array($data) ? $data : [];
    }

    protected function packingCsvToInts($value)
    {
        if (!is_array($value)) {
            $value = ($value === null || $value === '') ? [] : explode(',', (string)$value);
        }
        $ints = [];
        foreach ($value as $v) {
            if (is_numeric($v) && (int)$v > 0) {
                $ints[] = (int)$v;
            }
        }
        return array_values(array_unique($ints));
    }
}

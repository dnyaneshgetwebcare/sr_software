<?php

namespace backend\controllers;

use backend\models\CustomerMaster;
use backend\models\PaymentReportSearch;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\helpers\ArrayHelper;
use yii\web\Response;

class ReportController extends \yii\web\Controller
{
    public $enableCsrfValidation = false;

    private $jsonActions = [
        'masters',
        'payment-detail',
        'payment-daily-summary',
        'payment-detail-overview',
    ];

    // public function behaviors()
    // {
    //     return [
    //         'access' => [
    //             'class' => AccessControl::className(),
    //             'rules' => [
    //                 [
    //                     'actions' => ['error'],
    //                     'allow' => true,
    //                 ],
    //                 [
    //                     'actions' => array_merge(
    //                         ['index'],
    //                         $this->jsonActions
    //                     ),
    //                     'allow' => true,
    //                     'roles' => ['report'],
    //                 ],
    //             ],
    //         ],
    //         'verbs' => [
    //             'class' => VerbFilter::className(),
    //             'actions' => [
    //                 'masters' => ['get'],
    //                 'payment-detail' => ['get', 'post'],
    //                 'payment-daily-summary' => ['get', 'post'],
    //                 'payment-detail-overview' => ['get', 'post'],
    //             ],
    //         ],
    //     ];
    // }

    public function beforeAction($action)
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        if (in_array($action->id, $this->jsonActions, true)) {
            Yii::$app->response->format = Response::FORMAT_JSON;
        }

        return true;
    }

    /**
     * Renders the Yii2 host page that mounts the React report SPA.
     */
    public function actionIndex()
    {
        $allowed = ['detail', 'daily-summary', 'overview'];
        $initialView = Yii::$app->request->get('view', 'detail');
        if (!in_array($initialView, $allowed, true)) {
            $initialView = 'detail';
        }

        return $this->render('index', [
            'initialView' => $initialView,
        ]);
    }

    /**
     * Master lists used to populate the FilterPanel dropdowns.
     */
    public function actionMasters()
    {
        $customers = CustomerMaster::find()
            ->select(['id', 'name'])
            ->orderBy(['name' => SORT_ASC])
            ->asArray()
            ->all();

        return [
            'customers' => $customers,
            'modes' => [
                'Cash',
                'Google Pay',
                'Phone Pe',
                'Bank Transfer',
                'Paytm',
                'Other',
                'Credit',
                'Deposit',
            ],
            'types' => [
                'Advance',
                'Per-payment',
                'Final-Payment',
                'Return-Deposit',
                'Cancel-Charge',
                'Other-Charges',
                'Return-Payment',
            ],
            'received_by' => ['Varsha', 'Others'],
            'sendto' => ['Company', 'Varsha'],
            'received_during' => ['Booking', 'Pickup', 'Return', 'Other'],
        ];
    }

    public function actionPaymentDetail()
    {
        $search = new PaymentReportSearch();
        return $search->searchDetail($this->collectParams());
    }

    public function actionPaymentDailySummary()
    {
        $search = new PaymentReportSearch();
        return $search->searchDailySummary($this->collectParams());
    }

    public function actionPaymentDetailOverview()
    {
        $search = new PaymentReportSearch();
        return $search->searchDetailOverview($this->collectParams());
    }

    /**
     * Merges GET + POST so the React client can use either.
     * Handles array-style query strings (e.g. `mode[]=Cash&mode[]=Google%20Pay`).
     */
    private function collectParams()
    {
        $get = Yii::$app->request->get();
        $post = Yii::$app->request->post();
        return ArrayHelper::merge($get, $post);
    }
}

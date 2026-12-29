<?php
/** Danh sách action HTTP công khai của ứng dụng. Không định tuyến phương thức nội bộ MVC.
 *  Trưởng ca là cashier có is_shift_lead=1, không phải một role mới trong DB. */
final class AccessPolicy {
    const ALL = ['admin','manager','lead','cashier'];
    const MANAGEMENT = ['admin','manager'];
    const STOCK = ['admin','manager','lead'];

    public static function role(array $user): string {
        $role = strtolower((string)($user['role'] ?? ''));
        return $role === 'cashier' && (int)($user['is_shift_lead'] ?? 0) === 1 ? 'lead' : $role;
    }

    public static function routes(): array {
        $all=self::ALL; $mg=self::MANAGEMENT; $stock=self::STOCK; $admin=['admin']; $cash=['lead','cashier'];
        // [Controller, nhóm quyền, phương thức, action]; mặc định từ chối nếu không khai báo.
        $groups = [
            ['Auth',['guest'],'GET POST','login'], ['Auth',$all,'GET','logout'],
            ['Dashboard',$mg,'GET','index'], ['Pos',$all,'GET','index'],
            ['Ai',$mg,'GET','index forecast trendsDashboard trends marketBasket forecastRevenue forecastDemand'],
            ['Notification',$mg,'GET','index'],
            ['Category',$mg,'GET','index'], ['Category',$mg,'POST','store update'], ['Category',$admin,'POST','delete'],
            ['Product',$all,'GET','index'], ['Product',$mg,'GET','getRecipe exportFefoReport'],
            ['Product',$stock,'GET','getIngredientBatches getIngredientLogs'],
            ['Product',$stock,'POST','importIngredient auditIngredient updateBranchProductStock'],
            ['Product',$mg,'POST','toggleBranchStatus updateDirectProductExpiry updateBatchExpiry disposeBatch'],
            ['Product',$admin,'GET','create edit checkCode checkName generateSku checkIngredientCode checkIngredientName'],
            ['Product',$admin,'POST','store update delete storeIngredient updateIngredient deleteIngredient syncBestSeller saveRecipe'],
            ['Order',$all,'GET','index searchCustomer getRewards getShiftStatus getOrderHistory getActiveTableStates getReservations checkShiftTimeout'],
            ['Order',$all,'POST','registerCustomer checkout openShift closeShift reserveTable checkInReservation cancelReservation updateTableStatus syncTableOrderState createReservation'],
            ['Order',$mg,'GET','getFloorPlan'], ['Order',$mg,'POST','saveArea saveTable deleteTable deleteArea redeemGift'], ['Order',$admin,'POST','updateVatSetting'],
            ['OrderManage',$all,'GET','index getOrders getOrderDetail getReservations getReservationCancelRequests getCancelledOrders getCancelRequests'],
            ['OrderManage',$mg,'GET','exportExcel'], ['OrderManage',$all,'POST','requestReservationCancel'],
            ['OrderManage',$cash,'POST','requestCancel'], ['OrderManage',$mg,'POST','cancelOrder reviewCancelRequest reviewReservationCancelRequest cancelReservationDirect'],
            ['Customer',$all,'GET','index getCustomers getCustomerDetail getRewards getLoyaltySettings'],
            ['Customer',$all,'POST','saveCustomer'], ['Customer',$mg,'POST','adjustPoints sendBirthdayEmail'],
            ['Customer',$admin,'POST','saveReward deleteReward saveLoyaltySettings'], ['Customer',$admin,'GET','exportExcel'],
            ['Staff',$mg,'GET','index detail filterLogs'], ['Staff',$mg,'POST','save toggleStatus'], ['Staff',$admin,'POST','switchBranch saveBranch']
        ];
        $routes=[];
        foreach ($groups as [$controller,$roles,$methods,$actions]) {
            foreach (explode(' ',$actions) as $action) {
                $routes[strtolower($controller)][strtolower($action)]=[
                    'controller'=>$controller.'Controller','action'=>$action,'roles'=>$roles,'methods'=>explode(' ',$methods)
                ];
            }
        }
        return $routes;
    }
}

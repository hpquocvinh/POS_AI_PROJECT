<?php
// Kiểm thử chính sách định tuyến trên PHP CLI, không cần DB hoặc tài khoản thật.
require __DIR__.'/../web_pos/app/Core/AccessPolicy.php';
$routes=AccessPolicy::routes();
$count=0;
function verify($condition,$name) { global $count; if(!$condition){fwrite(STDERR,"FAIL $name\n");exit(1);} $count++;echo "PASS $name\n"; }
foreach($routes as $controller=>$actions){
    $src=file_get_contents(__DIR__.'/../web_pos/app/Controllers/'.reset($actions)['controller'].'.php');
    foreach($actions as $action=>$rule){
        verify(preg_match('/public\s+function\s+'.preg_quote($rule['action'],'/').'\s*\(/i',$src)===1,"route $controller/$action exists");
        verify(!in_array($action,['model','view','__construct'],true),"no internal action $controller/$action");
    }
}
verify(AccessPolicy::role(['role'=>'cashier','is_shift_lead'=>1])==='lead','shift lead effective role');
verify(AccessPolicy::role(['role'=>'cashier','is_shift_lead'=>0])==='cashier','cashier role');
verify(!in_array('cashier',$routes['ai']['forecast']['roles'],true),'cashier AI denied');
verify(!in_array('manager',$routes['staff']['switchbranch']['roles'],true),'manager switch denied');
verify(!in_array('lead',$routes['product']['delete']['roles'],true),'lead delete denied');
verify(in_array('lead',$routes['product']['importingredient']['roles'],true),'lead import allowed');
verify(!in_array('cashier',$routes['product']['importingredient']['roles'],true),'cashier import denied');
verify($routes['product']['delete']['methods']===['POST'],'delete POST only');
verify($routes['category']['delete']['methods']===['POST'],'category delete POST only');
echo "$count assertions passed".PHP_EOL;

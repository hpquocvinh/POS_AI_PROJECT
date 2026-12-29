<?php
require __DIR__.'/../web_pos/app/Core/BranchContext.php';
$s=['user'=>['role'=>'admin','branch_id'=>1],'current_branch_id'=>0,'working_branch_id'=>2];
function eq($a,$b){if($a!==$b)throw new RuntimeException("Branch context mismatch");}
eq(BranchContext::forController($s,'pos'),2);
eq(BranchContext::forController($s,'order'),2);
eq(BranchContext::forController($s,'orderManage'),0);
eq(BranchContext::forController($s,'dashboard'),0);
$s['user']['role']='cashier';eq(BranchContext::working($s),1);eq(BranchContext::reporting($s),1);
echo "PASS branch context
";

<?php
final class BranchContext {
    public static function working(array $session): int {
        $user=$session['user'] ?? [];
        if (($user['role']??'') !== 'admin') return (int)($user['branch_id']??0);
        $id=(int)($session['working_branch_id']??0);
        if ($id<=0) $id=(int)($session['current_branch_id']??0);
        return $id>0 ? $id : (int)($user['branch_id']??0);
    }
    public static function reporting(array $session): int {
        $user=$session['user']??[];
        return ($user['role']??'')==='admin' ? (int)($session['current_branch_id']??$user['branch_id']??0) : (int)($user['branch_id']??0);
    }
    public static function forController(array $session,string $controller): int {
        return in_array(strtolower($controller),['pos','order'],true) ? self::working($session) : self::reporting($session);
    }
}

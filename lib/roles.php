<?php
declare(strict_types=1);

function role_definitions(): array {
    return [
        'super_admin'=>['label'=>'Super Admin','capabilities'=>['site','content','operations','finance','support','accounts','roles']],
        'operations'=>['label'=>'Operations Manager','capabilities'=>['operations','accounts']],
        'finance'=>['label'=>'Finance Manager','capabilities'=>['finance']],
        'support'=>['label'=>'Support Agent','capabilities'=>['support']],
        'content'=>['label'=>'Content Manager','capabilities'=>['site','content']],
    ];
}
function actor_role(array $u): string {
    if(empty($u['is_staff']))return 'customer';
    if(!empty($u['is_superuser']))return 'super_admin';
    $r=(string)($u['rehmat_role']??'');
    return isset(role_definitions()[$r])&&$r!=='super_admin'?$r:'restricted';
}
function actor_capabilities(array $u): array {return role_definitions()[actor_role($u)]['capabilities']??[];}
function has_capability(array $u,string $c): bool {return in_array($c,actor_capabilities($u),true);}
function require_capability(string ...$allowed): array {
    $u=actor(true);
    foreach($allowed as $c)if(has_capability($u,$c))return $u;
    reject('Your staff role cannot perform this action.',403);
}
function staff_guard(string $path,string $method): void {
    $p=rtrim($path,'/');
    if(!preg_match('#\A/api/staff(?:/|$)#',$p))return;
    if($p==='/api/staff'){actor(true);return;}
    if($p==='/api/staff/settings'){
        $groups=[
            'site'=>['channel_url','contact_url','group_url','ceo_url','team_label','site_name','tagline','support_note','page_copy','theme','faq_list','support_enabled','show_public_stats'],
            'operations'=>['hen_label','hen_price_paisa','egg_price_paisa','plan_days','referral_points','quick_quantities','min_sale_eggs','max_sale_eggs','max_purchase_hens','sale_by_lot'],
            'finance'=>['withdrawals_enabled','merchant_enabled','merchant_method','merchant_title','merchant_number','confirmation_enabled','confirmation_title']
        ];
        if($method==='POST'){
            $u=actor(true);$keys=array_keys(body());$known=[];
            foreach($groups as $cap=>$fields){
                $known=array_merge($known,$fields);
                if(array_intersect($fields,$keys)&&!has_capability($u,$cap))reject('Your staff role cannot edit these settings.',403);
            }
            if(array_diff($keys,$known))reject('Unrecognized setting.');
        }else require_capability('site','operations','finance');
        return;
    }
    if(preg_match('#^/api/staff/roles(?:/|$)#',$p)){require_capability('roles');return;}
    if(preg_match('#^/api/staff/support(?:/|$)#',$p)){require_capability('support');return;}
    if($p==='/api/staff/announcements'){require_capability('content');return;}
    if(preg_match('#^/api/staff/content(?:/|$)#',$p)){require_capability('content');return;}
    if(preg_match('#^/api/staff/plans(?:/|$)#',$p)){require_capability('operations');return;}
    if(preg_match('#^/api/staff/reports(?:/|$)#',$p)){require_capability('finance','operations');return;}
    if(preg_match('#^/api/staff/orders(?:/|$)#',$p)){require_capability('finance');return;}
    if(preg_match('#^/api/staff/lots(?:/|$)#',$p)){require_capability('operations');return;}
    if(preg_match('#^/api/staff/users(?:/|$)#',$p)){
        if(str_ends_with($p,'/points')||str_ends_with($p,'/adjust'))require_capability('operations');
        else require_capability('accounts');
        return;
    }
    if($p==='/api/staff/rewards'){require_capability('content','operations');return;}
    if(str_starts_with($p,'/api/staff/rewards/items')){require_capability('content');return;}
    if(str_starts_with($p,'/api/staff/rewards/claims')){require_capability('operations');return;}
    if($p==='/api/staff/audit'){require_capability('roles');return;}
    reject('Staff endpoint not found.',404);
}
function roles_routes(string $method,string $path): bool {
    if(rtrim($path,'/')!=='/api/staff/roles')return false;
    $actor=require_capability('roles');
    if($method==='GET'){
        $list=rows('SELECT id,username,is_staff,is_superuser,is_active,rehmat_role FROM auth_user WHERE is_staff=1 ORDER BY is_superuser DESC,username LIMIT 200');
        $roles=[];
        foreach(role_definitions() as $key=>$role)$roles[]=['key'=>$key]+$role;
        $out=array_map(static fn($u)=>['id'=>(int)$u['id'],'username'=>$u['username'],'role'=>actor_role($u),'active'=>(bool)$u['is_active']],$list);
        respond(['users'=>$out,'roles'=>$roles]);
    }
    if($method!=='POST')reject('Method not allowed.',405);
    $d=body();$role=sval($d,'role',20);
    if($role==='super_admin'||!isset(role_definitions()[$role]))reject('Choose an assignable staff role.');
    if(isset($d['id'])){
        $id=integer($d,'id',1,2147483647);
        tx(function()use($actor,$id,$role){
            $u=one('SELECT id,is_superuser,rehmat_role FROM auth_user WHERE id=? AND is_staff=1 FOR UPDATE',[$id]);
            if(!$u)reject('Staff account not found.',404);
            if($u['is_superuser']||$id===(int)$actor['id'])reject('Super-admin roles are protected.',403);
            if($u['rehmat_role']!==$role){
                write('UPDATE auth_user SET rehmat_role=?,rehmat_epoch=rehmat_epoch+1 WHERE id=?',[$role,$id]);
                write('DELETE FROM rehmat_remember WHERE user_id=?',[$id]);
                admin_event((int)$actor['id'],'staff_role_changed',"Staff #$id assigned to $role.");
            }
        });
        respond(['ok'=>true]);
    }
    rate_limit('staff-role-invite',12);
    $username=user_name($d);
    [$id,$link]=tx(function()use($username,$role,$actor){
        $id=create_identity($username,bin2hex(random_bytes(28)),null,true,'',false);
        write('UPDATE auth_user SET rehmat_role=? WHERE id=?',[$role,$id]);
        $link=issue_reset(raw_user($id),false,true);
        admin_event((int)$actor['id'],'staff_invited',"Staff #$id invited for $role.");
        return [$id,$link];
    });
    respond(['id'=>$id,'role'=>$role,'setup_url'=>$link],201);
}

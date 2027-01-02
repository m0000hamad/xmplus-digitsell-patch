<?php
/** Simulate a group-filtering native server list, including a hidden transport. */
namespace App\Services {
    class AuthService {
        public static $viewer;
        public static function getUser() { return self::$viewer; }
    }
}
namespace App\Provider {
    class ConfigProvider {
        public function get($name) {
            return json_encode([['enabled'=>true,'servers'=>[11,12,13]],['enabled'=>false,'servers'=>[14]]]);
        }
    }
}
namespace App\Http\Models {
    class Model {
        public static $scope;
        protected static function boot() {}
        public static function start() { self::$scope = null; static::boot(); }
        public static function addGlobalScope($name,$scope) { self::$scope=$scope; }
    }
}
namespace Illuminate\Database\Capsule {
    class Manager {
        public static function table($table) { return new \CardQuery; }
    }
}
namespace {
    use App\Http\Models\Server;
    use App\Services\AuthService;
    require __DIR__.'/../patch/app/Http/Models/Server.php';
    final class CardQuery {
        public $wheres=[];
        public $rows=[11=>[1,3,2,91],12=>[1,3,0,0],13=>[0,1,0,0],14=>[1,1,0,0],91=>[1,4,0,0]];
        public function getQuery(){return $this;}
        public function getConnection(){return $this;}
        public function getSchemaBuilder(){return $this;}
        public function getColumnListing($table){return ['status','server_group','relay_type','relayid'];}
        public function table($table){return new self;}
        public function select($columns){
            if(in_array('server_group',$columns,true)) throw new RuntimeException('duplicate group');
            return $this;
        }
        public function selectRaw($sql,$args){foreach ($this->rows as &$row) $row[1]=(int)$args[0];return $this;}
        public function whereIn($column,$ids){$this->rows=array_intersect_key($this->rows,array_flip($ids));return $this;}
        public function where($column,$value){
            $index=array_search($column,$this->getColumnListing('servers'),true);
            $this->rows=array_filter($this->rows,static function ($row) use ($index,$value){return $row[$index]===$value;});
            return $this;
        }
        public function pluck($field){return $this;}
        public function all(){return array_column($this->rows,3);}
        public function fromSub($sub,$alias){$this->rows=$sub->rows;}
    }
    function verify($ok,$case){if(!$ok)throw new RuntimeException($case);echo "PASS $case\n";}
    $_SERVER['REQUEST_METHOD']='GET';
    $_SERVER['REQUEST_URI']='/portal/servers/?lang=fa';
    AuthService::$viewer=new class {
        public $id=7, $wallet=true;
        public function profileAccount(){return ['wallet'=>$this->wallet,'wallet_slots'=>[0=>[11,12,13]],'server_group'=>1];}
    };
    Server::start();
    $scope=Server::$scope;
    $query=new CardQuery;
    $scope($query);
    verify(array_keys($query->where('server_group',1)->rows)===[11,12],'selected cross-group nodes replace old group and disabled selection is excluded');
    $query=new CardQuery;
    $query->wheres=[['type'=>'Basic','column'=>'id','operator'=>'=','value'=>91]];
    $scope($query);
    verify(array_keys($query->rows)===[91],'private relay target resolved only for direct lookup');
    AuthService::$viewer->wallet=false;
    $query=new CardQuery;
    $scope($query);
    verify(array_keys($query->where('server_group',1)->where('status',1)->rows)===[14],'paid group is never projected');
    AuthService::$viewer=null;
    $query=new CardQuery;
    $scope($query);
    verify(!$query->rows,'missing viewer has no card access');
    foreach (['/admin/servers','/link/example','/portal/dashboard'] as $path) {
        $_SERVER['REQUEST_URI']=$path;
        Server::start();
        verify(!Server::$scope,'no card scope on '.$path);
    }
}

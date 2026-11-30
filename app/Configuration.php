<?php

namespace app;

use app\model\HeaderModel;
use app\controller\HomeController;
use app\controller\RegistroController;
use app\controller\LoginController;
use app\controller\JuegoController;
use app\model\RegistroModel;
use app\model\LoginModel;
use app\model\JuegoModel;
use app\controller\LobbyController;
use app\model\LobbyModel;
use app\controller\RankingController;
use app\model\RankingModel;
use app\controller\PerfilController;
use app\model\PerfilModel;
use app\controller\PartidaController;
use app\model\PartidaModel;
use app\controller\TrampitasController;
use app\model\TrampitasModel;
use app\controller\SugerenciasController;
use app\model\SugerenciasModel;
use app\controller\PreguntasController;
use app\model\PreguntasModel;
use app\controller\AdministracionController;
use app\model\ReportesModel;
use app\model\CategoriasModel;
use app\controller\ReportesController;

use app\controller\AdminController;
use app\model\AdminModel;

use MustacheRender;
use MyDatabase;
use Router;


require_once("helper/Autoloader.php");



class Configuration
{

    public function __construct()
    {
    }

    private function getHeaderModel()
    {
        return new HeaderModel($this->getDatabase());
    }

    public function getHomeController()
    {
        return new HomeController(
            $this->getRender()
        );
    }

    public function getRegistroController()
    {
        return new RegistroController(
            $this->getRegistroModel(),
            $this->getRender()
        );
    }

    public function getLoginController()
    {
        return new LoginController(
            function () {
                return $this->getLoginModel();
            },
            $this->getRender()
        );
    }
    public function getJuegoController()
    {
        $database = $this->getDatabase();

        return new JuegoController(
            new JuegoModel($database),
            $this->getRender(),
            new TrampitasModel($database),
            new CategoriasModel($database)
        );
    }

    private function getDatabase()
    {
        $config = parse_ini_file("config/config.ini");

        return new MyDatabase(
            $config["db_host"],
            $config["db_user"],
            $config["db_pass"],
            $config["db_name"]
        );
    }
    private function getRender()
    {
        return new MustacheRender($this->getHeaderModel());
    }
    private function getJuegoModel()
    {
        return new JuegoModel($this->getDatabase());
    }

    private function getRegistroModel()
    {
        return new RegistroModel(
            $this->getDatabase()
        );
    }

    private function getLoginModel()
    {
        return new LoginModel(
            $this->getDatabase()
        );
    }

    public function getLobbyController()
    {
        return new LobbyController(
            $this->getLobbyModel(),
            $this->getRender()
        );
    }

    private function getLobbyModel()
    {
        return new LobbyModel(
            $this->getDatabase()
        );
    }


    public function getRankingController()
    {
        return new RankingController(
            $this->getRankingModel(),
            $this->getRender()
        );
    }

    private function getRankingModel()
    {
        return new RankingModel($this->getDatabase());
    }

    public function getPerfilController()
    {
        return new PerfilController(
            $this->getPerfilModel(),
            $this->getRender()
        );
    }

    private function getPerfilModel()
    {
        return new PerfilModel(
            $this->getDatabase()
        );
    }


    public function getPartidaController()
    {
        return new PartidaController(
            $this->getPartidaModel(),
            $this->getRender()
        );
    }

    private function getPartidaModel()
    {
        return new PartidaModel(
            $this->getDatabase()
        );
    }


    public function getTrampitasController()
    {
        return new TrampitasController(
            $this->getTrampitasModel(),
            $this->getRender()
        );
    }

    private function getTrampitasModel()
    {
        return new TrampitasModel(
            $this->getDatabase()
        );
    }

    public function getSugerenciasController()
    {
        $database = $this->getDatabase();

        return new SugerenciasController(
            new SugerenciasModel($database, new CategoriasModel($database)),
            $this->getRender(),
            new CategoriasModel($database)
        );
    }

    private function getSugerenciasModel()
    {
        return new SugerenciasModel(
            $this->getDatabase()
        );
    }

    public function getPreguntasController()
    {
        $database = $this->getDatabase();

        return new PreguntasController(
            new PreguntasModel($database, new CategoriasModel($database)),
            $this->getRender(),
            new CategoriasModel($database)
        );
    }

    private function getPreguntasModel()
    {
        return new PreguntasModel(
            $this->getDatabase()
        );
    }

    public function getAdministracionController()
    {
        $database = $this->getDatabase();

        $categorias = new CategoriasModel($database);

        return new AdministracionController(
            new SugerenciasModel($database, $categorias),
            new PreguntasModel($database, $categorias),
            new ReportesModel($database),
            $categorias,
            $this->getRender()
        );
    }

    public function getAdminController()
    {
        return new AdminController(
            $this->getAdminModel(),
            $this->getRender()
        );
    }

    public function getReportesController()
    {
        $database = $this->getDatabase();

        return new ReportesController(
            new ReportesModel($database),
            $this->getRender()
        );
    }

    private function getAdminModel()
    {
        return new AdminModel($this->getDatabase());
    }

    public function getRouter()
    {
        return new Router($this, "home", "show");
    }
}

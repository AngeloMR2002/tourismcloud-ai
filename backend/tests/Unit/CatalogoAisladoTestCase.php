<?php

namespace Tests\Unit;

use App\Modules\Usuarios\Models\Usuario;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use stdClass;
use Throwable;

/** Contenedor sin bootstrap, archivos de entorno, sesión real ni conexiones. */
abstract class CatalogoAisladoTestCase extends TestCase
{
    protected Application $app;

    protected string $secreto;

    private mixed $aplicacionAnterior;

    private Container $contenedorAnterior;

    private ?ConnectionResolverInterface $resolverAnterior;

    protected function setUp(): void
    {
        parent::setUp();
        $this->aplicacionAnterior = Facade::getFacadeApplication();
        $this->contenedorAnterior = Container::getInstance();
        $this->resolverAnterior = Model::getConnectionResolver();
        $this->app = new Application(dirname(__DIR__, 2));
        $this->secreto = bin2hex(random_bytes(48));
        $this->app->instance('env', 'testing');
        $this->app->instance('config', new Repository([
            'app' => ['key' => 'clave-ficticia-solo-para-pruebas'],
            'services' => ['resiliencia' => ['espera_base_ms' => 0]],
            'catalogo' => [
                'url' => 'https://catalogo.test', 'timeout' => 10, 'connect_timeout' => 3,
                'identidad' => [
                    'version' => 1, 'emisor' => 'tourismcloud-monolito', 'audiencia' => 'tourismcloud-catalogo',
                    'algoritmo' => 'HS256', 'tipo' => 'tourismcloud-admin+jwt', 'identificador_clave' => 'catalogo-v1',
                    'vigencia' => 30, 'secreto' => $this->secreto,
                ],
            ],
        ]));
        $this->app->instance('validator', new Factory(new Translator(new ArrayLoader, 'es'), $this->app));
        // Estado del circuit breaker de LlamadaServicio, en memoria y sin escribir logs.
        $this->app->instance('cache', new CacheRepository(new ArrayStore));
        $this->app->instance('log', new NullLogger);
        $bloqueo = new class implements ConnectionResolverInterface
        {
            public function connection($name = null): never
            {
                throw new LogicException('Conexiones de base de datos prohibidas en estas pruebas.');
            }

            public function getDefaultConnection(): string
            {
                return 'prohibida';
            }

            public function setDefaultConnection($name): never
            {
                throw new LogicException('No se permite configurar conexiones reales.');
            }
        };
        $this->app->instance('db', $bloqueo);
        Model::setConnectionResolver($bloqueo);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->app);
        Http::swap(new HttpFactory);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->aplicacionAnterior);
        Container::setInstance($this->contenedorAnterior);
        if ($this->resolverAnterior === null) {
            Model::unsetConnectionResolver();
        } else {
            Model::setConnectionResolver($this->resolverAnterior);
        }
        parent::tearDown();
    }

    protected function peticion(?Usuario $usuario = null): Request
    {
        $request = Request::create('/operador/actividades', 'POST', [
            'operador_id' => '999', 'rol' => 'administrador', 'estado' => 'inactivo',
        ]);
        $request->cookies->set('identidad', '999');
        $request->setUserResolver(static function ($guard) use ($usuario): ?Usuario {
            self::assertSame('web', $guard);

            return $usuario;
        });

        return $request;
    }

    protected function operador(array $atributos = []): Usuario
    {
        $usuario = new Usuario;
        $usuario->setRawAttributes(array_replace(['id' => 42, 'rol' => 'operador_turistico', 'estado' => 'activo'], $atributos));
        $usuario->exists = true;

        return $usuario;
    }

    protected function decodificar(string $token): stdClass
    {
        return JWT::decode($token, new Key($this->secreto, 'HS256'));
    }

    protected function capturar(string $clase, callable $operacion): Throwable
    {
        try {
            $operacion();
        } catch (Throwable $exception) {
            self::assertInstanceOf($clase, $exception);

            return $exception;
        }
        self::fail('La operación debía rechazar la petición.');
    }
}

<?php

/*
 * East Website.
 *
 * LICENSE
 *
 * This source file is subject to the 3-Clause BSD license
 * it is available in LICENSE file at the root of this package
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to richard@teknoo.software so we can send you a copy immediately.
 *
 *
 * @copyright   Copyright (c) EIRL Richard Déloge (https://deloge.io - richard@deloge.io)
 * @copyright   Copyright (c) SASU Teknoo Software (https://teknoo.software - contact@teknoo.software)
 *
 * @link        https://teknoo.software/east-collection/website Project website
 *
 * @license     http://teknoo.software/license/bsd-3         3-Clause BSD License
 * @author      Richard Déloge <richard@teknoo.software>
 */

declare(strict_types=1);

namespace Teknoo\Tests\East\Website\Behat;

use Behat\Behat\Context\Context;
use Behat\Hook\AfterScenario;
use Behat\Hook\BeforeScenario;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use DI\Container;
use DI\ContainerBuilder;
use DateTime;
use DateTimeInterface;
use Doctrine\Persistence\Mapping\ClassMetadata;
use Doctrine\Persistence\Mapping\ClassMetadataFactory;
use Doctrine\Persistence\ObjectManager;
use Doctrine\Persistence\ObjectRepository;
use Exception;
use Laminas\Diactoros\ResponseFactory;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\ServerRequestFactory;
use Laminas\Diactoros\StreamFactory;
use Laminas\Diactoros\UploadedFileFactory;
use Laminas\Diactoros\Uri;
use PHPUnit\Framework\Assert;
use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use ReflectionObject;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder as SfContainerBuilder;
use Symfony\Component\HttpFoundation\Request as SfRequest;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\PasswordHasher\Hasher\SodiumPasswordHasher;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Teknoo\DI\SymfonyBridge\DIBridgeBundle;
use Teknoo\East\CommonBundle\Object\PasswordAuthenticatedUser;
use Teknoo\East\CommonBundle\TeknooEastCommonBundle;
use Teknoo\East\Common\Contracts\Object\IdentifiedObjectInterface;
use Teknoo\East\Common\Contracts\Recipe\Step\GetStreamFromMediaInterface;
use Teknoo\East\Common\Doctrine\Writer\ODM\MediaWriter as OdmMediaWriter;
use Teknoo\East\Common\Loader\MediaLoader;
use Teknoo\East\Common\Object\Media as BaseMedia;
use Teknoo\East\Common\Object\Media;
use Teknoo\East\Common\Object\StoredPassword;
use Teknoo\East\Common\Object\User;
use Teknoo\East\Common\Recipe\Plan\RenderMediaEndPoint;
use Teknoo\East\Common\Recipe\Plan\RenderStaticContentEndPoint;
use Teknoo\East\FoundationBundle\EastFoundationBundle;
use Teknoo\East\Foundation\Client\ClientInterface;
use Teknoo\East\Foundation\Client\ResponseInterface as EastResponse;
use Teknoo\East\Foundation\EndPoint\RecipeEndPoint;
use Teknoo\East\Foundation\Manager\Manager;
use Teknoo\East\Foundation\Manager\ManagerInterface;
use Teknoo\East\Foundation\Middleware\MiddlewareInterface;
use Teknoo\East\Foundation\Recipe\PlanInterface;
use Teknoo\East\Foundation\Router\Result;
use Teknoo\East\Foundation\Router\ResultInterface as RouterResultInterface;
use Teknoo\East\Foundation\Router\RouterInterface;
use Teknoo\East\Foundation\Template\EngineInterface;
use Teknoo\East\Foundation\Template\ResultInterface;
use Teknoo\East\Foundation\Time\DatesService;
use Teknoo\East\Twig\Template\Engine;
use Teknoo\East\Website\Object\Tag;
use Teknoo\East\Website\Recipe\Plan\ListAllPostsEndPoint;
use Teknoo\East\Website\Recipe\Plan\ListAllPostsOfTagsEndPoint;
use Teknoo\East\WebsiteBundle\TeknooEastWebsiteBundle;
use Teknoo\East\Website\Contracts\DBSource\Repository\ContentRepositoryInterface;
use Teknoo\East\Website\Doctrine\Object\Content;
use Teknoo\East\Website\Doctrine\Object\Post;
use Teknoo\East\Website\Loader\ContentLoader;
use Teknoo\East\Website\Loader\ItemLoader;
use Teknoo\East\Website\Loader\TypeLoader;
use Teknoo\East\Website\Object\Block;
use Teknoo\East\Website\Object\BlockType;
use Teknoo\East\Website\Object\Type;
use Teknoo\East\Website\Object\Environment as WebsiteEnvironment;
use Teknoo\East\Website\Contracts\Recipe\Step\LoadAuthenticatedUserInterface;
use Teknoo\East\Foundation\Session\SessionInterface;
use Teknoo\East\Common\Contracts\User\UserInterface;
use Teknoo\East\Foundation\Manager\ManagerInterface as EastManagerInterface;
use Behat\Gherkin\Node\TableNode;
use Teknoo\East\Website\Recipe\Plan\RenderDynamicContentEndPoint;
use Teknoo\East\Website\Recipe\Plan\RenderDynamicPostEndPoint;
use Teknoo\Recipe\Promise\PromiseInterface;
use Throwable;
use Twig\Environment;

use function array_key_exists;
use function array_filter;
use function array_pop;
use function array_reverse;
use function array_values;
use function bin2hex;
use function current;
use function define;
use function defined;
use function dirname;
use function error_reporting;
use function explode;
use function fopen;
use function in_array;
use function is_numeric;
use function json_decode;
use function is_string;
use function json_encode;
use function method_exists;
use function parse_str;
use function preg_match;
use function random_bytes;
use function random_int;
use function str_replace;
use function strlen;
use function trim;

/**
 * Defines application features from the specific context.
 */
class FeatureContext implements Context
{
    use ApiTrait;

    public ?Container $container = null;

    private ?BaseKernel $symfonyKernel = null;

    /*
     * In API mode, the Symfony kernel uses the real Twig engine (with templates shipped by bundles) and the real
     * Symfony Serializer, instead of the twig mock
     */
    private bool $apiMode = false;

    private ?RouterInterface $router = null;

    public string $locale = 'en';

    private ?ClientInterface $client = null;

    public array $objectRepository = [];

    private ?MediaLoader $mediaLoader = null;

    private ?ContentLoader $contentLoader = null;

    private ?ItemLoader $itemLoader = null;

    private ?TypeLoader $typeLoader = null;

    private ?RecipeEndPoint $mediaEndPoint = null;

    private ?RecipeEndPoint $contentEndPoint = null;

    private ?RecipeEndPoint $postsEndPoint = null;

    private ?RecipeEndPoint $postEndPoint = null;

    private ?RecipeEndPoint $staticEndPoint = null;

    private ?Type $type = null;

    public ?EngineInterface $templating = null;

    public ?Environment $twig = null;

    public ?string $templateToCall = null;

    public ?string $templateContent = null;

    public ?ResponseInterface $response = null;

    public ?Throwable $error = null;

    public $createdObjects = [];

    public $updatedObjects = [];

    public $tags = [];

    private ?DateTimeInterface $now = null;

    private ?MemorySession $session = null;

    #[BeforeScenario]
    public function prepareScenario(): void
    {
        error_reporting(E_ALL);

        WebsiteEnvironment::reset();
        $this->session = null;

        //Common Doctrine repositories, used with the in-memory object manager, can not hydrate references
        if (!defined('TEKNOO_EAST_IN_TEST_MODE')) {
            define('TEKNOO_EAST_IN_TEST_MODE', true);
        }
    }

    #[AfterScenario]
    public function shutdownSymfonyKernel(): void
    {
        //Since Symfony 8.2, the exception handler installed by a kernel keeps the handler it replaced, and so the
        //previous kernel, until the kernel is reset: without a shutdown, all kernels of the run stay in memory
        $this->symfonyKernel?->shutdown();
    }

    #[Given('I have DI initialized')]
    public function iHaveDiInitialized(): void
    {
        $containerDefinition = new ContainerBuilder();
        $rootDir = dirname(__DIR__, 2);
        $containerDefinition->addDefinitions(
            include $rootDir.'/vendor/teknoo/east-foundation/src/di.php'
        );
        $containerDefinition->addDefinitions(
            include $rootDir.'/vendor/teknoo/east-common/src/di.php'
        );
        $containerDefinition->addDefinitions(
            include $rootDir.'/vendor/teknoo/east-common/infrastructures/doctrine/di.php'
        );
        $containerDefinition->addDefinitions(
            include $rootDir.'/vendor/teknoo/east-common/infrastructures/di.php'
        );
        $containerDefinition->addDefinitions(
            include $rootDir . '/src/di.php'
        );
        $containerDefinition->addDefinitions(
            include $rootDir.'/infrastructures/doctrine/di.php'
        );

        $this->container = $containerDefinition->build();

        $this->container->set(ObjectManager::class, $this->buildObjectManager());

        $this->container->get(DatesService::class)->setCurrentDate($this->getCurrentDate());
    }

    private function getCurrentDate(): DateTimeInterface
    {
        return $this->now ??= new DateTime();
    }

    #[Given('I have DI With Symfony initialized')]
    public function iHaveDiWithSymfonyInitialized(): void
    {
        $this->symfonyKernel = $this->buildSymfonyKernel(false);
    }

    #[Given('I have DI With Symfony initialized for API')]
    public function iHaveDiWithSymfonyInitializedForApi(): void
    {
        $this->symfonyKernel = $this->buildSymfonyKernel(true);
    }

    private function buildSymfonyKernel(bool $apiMode): BaseKernel
    {
        $this->locale = 'en';
        $this->apiMode = $apiMode;

        return new class ($this, 'test', $apiMode) extends BaseKernel {
            use MicroKernelTrait;

            private FeatureContext $context;

            private bool $apiMode;

            public function __construct(FeatureContext $context, string $environment, bool $apiMode)
            {
                $this->context = $context;
                $this->apiMode = $apiMode;

                parent::__construct($environment, false);
            }

            public function getProjectDir(): string
            {
                return dirname(__DIR__, 2);
            }

            public function getCacheDir(): string
            {
                return dirname(__DIR__).'/var/cache';
            }

            public function getLogDir(): string
            {
                return dirname(__DIR__).'/var/logs';
            }

            public function registerBundles(): iterable
            {
                yield new FrameworkBundle();
                yield new EastFoundationBundle();
                yield new TeknooEastCommonBundle();
                yield new TeknooEastWebsiteBundle();
                yield new DIBridgeBundle();
                yield new SecurityBundle();

                if ($this->apiMode) {
                    yield new TwigBundle();
                }
            }

            protected function configureContainer(SfContainerBuilder $container, LoaderInterface $loader)
            {
                $loader->load(__DIR__.'/config/packages/*.yaml', 'glob');
                $loader->load(__DIR__.'/config/services.yaml');

                if ($this->apiMode) {
                    $loader->load(__DIR__.'/config/api/*.yaml', 'glob');
                } else {
                    $loader->load(__DIR__.'/config/html/*.yaml', 'glob');
                }

                $container->setParameter('container.autowiring.strict_mode', true);
                $container->setParameter('container.dumper.inline_class_loader', true);
            }

            protected function configureRoutes($routes): void
            {
                $thisDir = __DIR__;
                $rootDir = dirname(__DIR__, 2);
                //API routes are imported before `r*.yaml` files, because of the catch-all route `/{slug}`, and in all
                //modes, because the router's cache is shared between kernels
                if ($routes instanceof RoutingConfigurator) {
                    $routes->import($rootDir . '/infrastructures/symfony/config/admin_*.yaml', 'glob')
                        ->prefix('/admin');
                    $routes->import($rootDir . '/infrastructures/symfony/config/api_admin_*.yaml', 'glob')
                        ->prefix('/api/v1/admin');
                    $routes->import($rootDir . '/infrastructures/symfony/config/api_routing*.yaml', 'glob')
                        ->prefix('/api/v1');
                    $routes->import($thisDir . '/config/routes/*.yaml', 'glob');
                    $routes->import($rootDir . '/infrastructures/symfony/config/r*.yaml', 'glob');
                } else {
                    $routes->import($rootDir . '/infrastructures/symfony/config/admin_*.yaml', '/admin', 'glob');
                    $routes->import(
                        $rootDir . '/infrastructures/symfony/config/api_admin_*.yaml',
                        '/api/v1/admin',
                        'glob',
                    );
                    $routes->import($rootDir . '/infrastructures/symfony/config/api_routing*.yaml', '/api/v1', 'glob');
                    $routes->import($thisDir . '/config/routes/*.yaml', '/', 'glob');
                    $routes->import($rootDir . '/infrastructures/symfony/config/r*.yaml', '/', 'glob');
                }
            }

            protected function getContainerClass(): string
            {
                $characters = 'abcdefghijklmnopqrstuvwxyz';
                $str = '';
                for ($i = 0; $i < 10; ++$i) {
                    $str .= $characters[random_int(0, strlen($characters) - 1)];
                }

                return $str;
            }
        };
    }

    public function buildObjectManager(): ObjectManager
    {
        return new readonly class ($this) implements ObjectManager {
            private FeatureContext $featureContext;

            /**
             *  constructor.
             */
            public function __construct(FeatureContext $featureContext)
            {
                $this->featureContext = $featureContext;
            }

            public function find($className, $id): ?object
            {
            }

            /**
             * @param IdentifiedObjectInterface $object
             */
            public function persist($object): void
            {
                if ($id = $object->getId()) {
                    $this->featureContext->updatedObjects[$id] = $object;
                } else {
                    $object->setId(bin2hex(random_bytes(23)));
                    $class = explode('\\', $object::class);
                    $this->featureContext->createdObjects[array_pop($class)][] = $object;

                    $this->featureContext->getObjectRepository($object::class)->setObject(['id' => $object->getId()], $object);
                }
            }

            public function remove($object): void
            {
            }

            public function clear($objectName = null): void
            {
            }

            public function detach($object): void
            {
            }

            public function refresh($object): void
            {
            }

            public function flush(): void
            {
            }

            public function getRepository($className): ObjectRepository
            {
                return $this->featureContext->getObjectRepository($className);
            }

            public function getClassMetadata($className): ClassMetadata
            {
            }

            public function getMetadataFactory(): ClassMetadataFactory
            {
            }

            public function initializeObject($obj): void
            {
            }

            public function contains($object): bool
            {
            }

            public function isUninitializedObject(mixed $value): bool
            {
                return false;
            }
        };
    }

    public function getObjectRepository(string $className): ObjectRepository
    {
        return $this->objectRepository[$className] ??= new class ($className) implements ObjectRepository {
            private readonly string $className;

            /**
             * @var object
             */
            private $object;

            private array $allObjects = [];

            /**
             * @var array<int, array{0: array, 1: object}>
             */
            private array $objectsWithCriteria = [];

            private array $criteria = [];

            public function __construct(string $className)
            {
                $this->className = $className;
            }

            /**
             * @param object $object
             * @return $this
             */
            public function setObject(array $criteria, $object): self
            {
                $this->criteria = $criteria;
                $this->object = $object;
                $this->allObjects[] = $object;
                $this->objectsWithCriteria[] = [$criteria, $object];

                return $this;
            }

            /**
             * Extract from the criteria the names of the environments to filter (`'environment' => InclusiveOr(...)`
             * is converted to `'or' => [['environment' => [names]], ['environment' => null]]` by the common
             * repository), and remove them from the criteria
             */
            private function extractEnvironments(array &$criteria): ?array
            {
                if (!isset($criteria['or'][0]['environment']) || !is_array($criteria['or'][0]['environment'])) {
                    return null;
                }

                $environments = $criteria['or'][0]['environment'];
                unset($criteria['or']);

                return $environments;
            }

            private function isInEnvironments(object $object, ?array $environments): bool
            {
                if (null === $environments || !method_exists($object, 'getEnvironment')) {
                    return true;
                }

                return in_array($object->getEnvironment()->getName(), $environments, true);
            }

            public function find($id): ?object
            {
            }

            public function findAll(): array
            {
                return [];
            }

            public function findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null): array
            {
                $environments = $this->extractEnvironments($criteria);

                return array_values(
                    array_filter(
                        array_reverse($this->allObjects),
                        fn (object $object): bool => $this->isInEnvironments($object, $environments),
                    )
                );
            }

            public function findOneBy(array $criteria): ?object
            {
                if (array_key_exists('deletedAt', $criteria)) {
                    unset($criteria['deletedAt']);
                }

                if (isset($criteria['or'][0]['active'])) {
                    unset($criteria['or']);
                }

                $environments = $this->extractEnvironments($criteria);

                if (
                    isset($criteria['slug'])
                    && ('page-with-error' === $criteria['slug'] || 'post-with-error' === $criteria['slug'])
                ) {
                    throw new Exception('Error', 404);
                }

                //The last registered object first
                foreach (array_reverse($this->objectsWithCriteria) as [$objectCriteria, $object]) {
                    if ($objectCriteria == $criteria && $this->isInEnvironments($object, $environments)) {
                        return $object;
                    }
                }

                return null;
            }

            public function getClassName(): string
            {
                return $this->className;
            }
        };
    }

    #[Given('a Media Loader')]
    public function aMediaLoader(): void
    {
        $this->mediaLoader = $this->container->get(MediaLoader::class);
    }

    #[Given('a Item Loader')]
    public function aItemLoader(): void
    {
        $this->itemLoader = $this->container->get(ItemLoader::class);
    }

    #[Given('a Type Loader')]
    public function aTypeLoader(): void
    {
        $this->typeLoader = $this->container->get(TypeLoader::class);
    }

    #[Given('an available image called :name')]
    public function anAvailableImageCalled(string $name): void
    {
        $media = new class () extends Media {
            /**
             * @inheritDoc
             */
            public function getResource()
            {
                $hf = fopen('php://memory', 'rw');
                fwrite($hf, 'fooBar');
                fseek($hf, 0);

                return $hf;
            }
        };

        current($this->objectRepository)->setObject(
            [
                'or' => [
                    ['id' => $name],
                    ['metadata.legacyId' => $name,]
                ]
            ],
            $media->setId($name)
                ->setName($name)
        );
    }

    #[Given('a Endpoint able to serve resource from database.')]
    public function aEndpointAbleToServeResourceFromDatabase(): void
    {
        $this->container->set(
            GetStreamFromMediaInterface::class,
            new class ($this->container->get(StreamFactoryInterface::class)) implements GetStreamFromMediaInterface {
                protected StreamFactoryInterface $streamFactory;

                public function __construct(StreamFactoryInterface $streamFactory)
                {
                    $this->streamFactory = $streamFactory;
                }

                public function __invoke(
                    BaseMedia $media,
                    ManagerInterface $manager
                ): GetStreamFromMediaInterface {
                    $hf = fopen('php://memory', 'rw+');
                    fwrite($hf, 'fooBar');
                    fseek($hf, 0);

                    $stream = $this->streamFactory->createStreamFromResource($hf);

                    $manager->updateWorkPlan([
                        StreamInterface::class => $stream,
                    ]);

                    return $this;
                }
            }
        );

        $this->mediaEndPoint = new RecipeEndPoint(
            $this->container->get(RenderMediaEndPoint::class),
            $this->container
        );
    }

    #[Given('I register a router')]
    public function iRegisterARouter(): void
    {
        $this->router = new class () implements RouterInterface {
            private array $routes = [];

            private array $params = [];

            public function registerRoute(string $route, callable $controller, array $params = []): self
            {
                $this->routes[$route] = $controller;
                $this->params[$route] = $params;

                return $this;
            }

            /**
             * @inheritDoc
             */
            public function execute(
                ClientInterface $client,
                MessageInterface $request,
                ManagerInterface $manager
            ): MiddlewareInterface {
                if (!$request instanceof ServerRequestInterface) {
                    return $this;
                }

                $path = $request->getUri()->getPath();

                foreach ($this->routes as $route => $endpoint) {
                    $values = [];
                    if (preg_match($route, $path, $values)) {
                        $result = new Result($endpoint);
                        $request = $request->withAttribute(RouterInterface::ROUTER_RESULT_KEY, $result);

                        foreach ($values as $key => $value) {
                            if (!is_numeric($key)) {
                                $request = $request->withAttribute($key, $value);
                            }
                        }

                        foreach ($this->params[$route] as $key => $value) {
                            $request = $request->withAttribute($key, $value);
                        }

                        if ('/posts' === $path) {
                            $manager->updateWorkPlan([
                                'itemsPerPage' => 10,
                                'page' => '1',
                                'template' => 'Acme:MyBundle:list.html.twig',
                            ]);
                        }

                        $manager->updateWorkPlan([RouterResultInterface::class => $result]);

                        $manager->continueExecution($client, $request);

                        break;
                    }
                }

                return $this;
            }
        };

        $this->container->set(RouterInterface::class, $this->router);
    }

    #[Given('The router can process the request :url to controller :controllerName')]
    public function theRouterCanProcessTheRequestToController(string $url, string $controllerName): void
    {
        $controller = null;
        $params = [];
        switch ($controllerName) {
            case 'contentEndPoint':
                $controller = $this->contentEndPoint;
                break;
            case 'postEndPoint':
                $controller = $this->postEndPoint;
                break;
            case 'postsEndPoint':
                $controller = $this->postsEndPoint;
                break;
            case 'staticEndPoint':
                $params = ['template' => 'Acme:MyBundle:template.html.twig'];
                $controller = $this->staticEndPoint;
                break;
            case 'mediaEndPoint':
                $controller = $this->mediaEndPoint;
                break;
        }

        if (null !== $controller) {
            $this->router->registerRoute($url, $controller, $params);
        }
    }

    private function buildClient(): ClientInterface
    {
        $this->client = new readonly class ($this) implements ClientInterface {
            private FeatureContext $context;

            /**
             *  constructor.
             */
            public function __construct(FeatureContext $context)
            {
                $this->context = $context;
            }

            /**
             * @inheritDoc
             */
            public function updateResponse(callable $modifier): ClientInterface
            {
                $modifier($this, $this->context->response);

                return $this;
            }

            /**
             * @inheritDoc
             */
            public function acceptResponse(EastResponse | MessageInterface $response): ClientInterface
            {
                $this->context->response = $response;

                return $this;
            }

            /**
             * @inheritDoc
             */
            public function sendResponse(EastResponse | MessageInterface | null $response = null, bool $silently = false): ClientInterface
            {
                if (!empty($response)) {
                    $this->context->response = $response;
                }

                return $this;
            }

            /**
             * @inheritDoc
             */
            public function errorInRequest(Throwable $throwable, bool $silently = false): ClientInterface
            {
                $this->context->error = $throwable;

                return $this;
            }

            public function mustSendAResponse(): ClientInterface
            {
                return $this;
            }

            public function sendAResponseIsOptional(): ClientInterface
            {
                return $this;
            }
        };

        return $this->client;
    }

    private function buildManager(ServerRequest $request): Manager
    {
        $manager = new Manager($this->container->get(PlanInterface::class));

        $this->response = null;
        $this->error = null;

        $this->buildClient();

        $manager->receiveRequest(
            $this->client,
            $request
        );

        return $manager;
    }

    #[When('The server will receive the request :url')]
    public function theServerWillReceiveTheRequest(string $url): void
    {
        $request = new ServerRequest();
        $request = $request->withAttribute('errorTemplate', '<error>-error');
        $request = $request->withMethod('GET');
        $request = $request->withUri(new Uri($url));
        $query = [];
        parse_str($request->getUri()->getQuery(), $query);
        $request = $request->withQueryParams($query);

        if (null !== $this->session) {
            $request = $request->withAttribute(SessionInterface::ATTRIBUTE_KEY, $this->session);
        }

        $this->buildManager($request);
    }

    #[Then('The client must accept a response')]
    public function theClientMustAcceptAResponse(): void
    {
        Assert::assertInstanceOf(ResponseInterface::class, $this->response);
        Assert::assertNull($this->error);
    }

    #[Then('I should get :body')]
    public function iShouldGet(string $body): void
    {
        Assert::assertEquals($body, (string) $this->response->getBody());
    }

    #[Then('The client must accept an error')]
    public function theClientMustAcceptAnError(): void
    {
        Assert::assertNull($this->response);
        Assert::assertInstanceOf(Throwable::class, $this->error);
    }

    #[Then('The client must accept an error with the code :code')]
    public function theClientMustAcceptAnErrorWithTheCode(string $code): void
    {
        $this->theClientMustAcceptAnError();
        Assert::assertEquals((int) $code, $this->error->getCode());
    }

    #[Given('the environments definitions:')]
    public function theEnvironmentsDefinitions(TableNode $table): void
    {
        $definitions = [];
        foreach ($table->getHash() as $row) {
            $definitions[$row['name']] = $row['parent'];
        }

        $this->container->set('teknoo.east.website.definitions.environments', $definitions);
    }

    #[Given('the environment :name is restricted to the roles :roles')]
    public function theEnvironmentIsRestrictedToTheRoles(string $name, string $roles): void
    {
        $access = [];
        if ($this->container->has('teknoo.east.website.definitions.environments_access')) {
            $access = $this->container->get('teknoo.east.website.definitions.environments_access');
        }

        $access[$name] = explode(',', $roles);
        $this->container->set('teknoo.east.website.definitions.environments_access', $access);
    }

    #[Given('a session storage')]
    public function aSessionStorage(): void
    {
        $this->session = new MemorySession();
    }

    #[Given('the session contains the environment :name')]
    public function theSessionContainsTheEnvironment(string $name): void
    {
        $this->session ??= new MemorySession();
        $this->session->set('website-env', $name);
    }

    #[Then('the session must contain the environment :name')]
    public function theSessionMustContainTheEnvironment(string $name): void
    {
        Assert::assertInstanceOf(MemorySession::class, $this->session);
        Assert::assertTrue($this->session->has('website-env'));
        Assert::assertEquals($name, $this->session->value('website-env'));
    }

    #[Then('the session must not contain an environment')]
    public function theSessionMustNotContainAnEnvironment(): void
    {
        Assert::assertInstanceOf(MemorySession::class, $this->session);
        Assert::assertFalse($this->session->has('website-env'));
    }

    #[Given('an authenticated user with the roles :roles')]
    public function anAuthenticatedUserWithTheRoles(string $roles): void
    {
        $user = (new User())
            ->setEmail('visitor@teknoo.software')
            ->setRoles(explode(',', $roles));

        $this->container->set(
            LoadAuthenticatedUserInterface::class,
            new class ($user) implements LoadAuthenticatedUserInterface {
                public function __construct(
                    private readonly UserInterface $user,
                ) {
                }

                public function __invoke(
                    EastManagerInterface $manager,
                    ?UserInterface $currentUser = null,
                ): LoadAuthenticatedUserInterface {
                    $manager->updateWorkPlan([UserInterface::class => $this->user]);

                    return $this;
                }
            }
        );
    }

    #[Given('a Content Loader')]
    public function aContentLoader(): void
    {
        $this->contentLoader = new ContentLoader(
            $this->container->get(ContentRepositoryInterface::class)
        );
    }

    #[Given('a type of :contentType, called :name with :blockNumber blocks :blocks and template :template with :config')]
    public function aTypeOfPageCalledWithBlocksAndTemplateWith(
        string $name,
        int $blockNumber,
        string $blocks,
        string $template,
        string $config,
        string $contentType
    ): void {
        $this->type = new Type();
        $this->type->setName($name);
        $blocksList = [];
        foreach (explode(',', $blocks) as $blockName) {
            $blocksList[] = new Block($blockName, BlockType::Text);
        }

        $this->type->setBlocks($blocksList);
        $this->type->setTemplate($template);
        $this->templateToCall = $template;
        $this->templateContent = $config;
    }

    private function getTag(string $name): Tag
    {
        return $this->tags[$name] ??= (new Tag())->setName($name)->setSlug($name);
    }

    #[Given('an available :contentType with the slug :slug of type :type')]
    #[Given('an available :contentType with the slug :slug of type :type and tag :tag')]
    #[Given('an available :contentType with the slug :slug of type :type in the environment :environment')]
    public function anAvailablePageWithTheSlugOfType(
        string $contentType,
        string $slug,
        string $type,
        ?string $tag = null,
        ?string $environment = null,
    ): void {
        $className = match($contentType) {
            'post' => Post::class,
            default => Content::class,
        };

        $object = (new $className())
            ->setSlug($slug)
            ->setType($this->type)
            ->setParts(['block1' => 'hello', 'block2' => 'world'])
            ->setSanitizedParts(['block1' => 'hello', 'block2' => 'world'], 'fooBar')
            ->setPublishedAt(new DateTime('2017-11-25'));

        if (null !== $environment) {
            $object->setEnvironment(WebsiteEnvironment::get($environment));
        }

        if ($tag !== null && $tag !== '' && $tag !== '0') {
            $object->setTags([$this->getTag($tag)]);
        }

        $this->getObjectRepository($className)
            ->setObject(
                [
                    'publishedAt' => [
                        'lte' => $this->getCurrentDate(),
                    ],
                    'slug' => $slug,
                ],
                $object
            );
    }

    #[Given('a Endpoint able to render and serve page.')]
    public function aEndpointAbleToRenderAndServePage(): void
    {
        $this->contentEndPoint = new RecipeEndPoint(
            $this->container->get(RenderDynamicContentEndPoint::class),
            $this->container
        );
    }

    #[Given('a Endpoint able to render and serve post.')]
    public function aEndpointAbleToRenderAndServePost(): void
    {
        $this->postEndPoint = new RecipeEndPoint(
            $this->container->get(RenderDynamicPostEndPoint::class),
            $this->container
        );
    }

    #[Given('a Endpoint able to render and serve list of posts.')]
    public function aEndpointAbleToRenderAndServeListOfPosts(): void
    {
        $this->postsEndPoint = new RecipeEndPoint(
            $this->container->get(ListAllPostsEndPoint::class),
            $this->container
        );

        $this->templateToCall = 'Acme:MyBundle:list.html.twig';
        $this->templateContent = 'list: {posts}';
    }

    public function buildResultObject(string $body): ResultInterface
    {
        return $result = new readonly class ($body) implements ResultInterface {
            private string $content;

            public function __construct(string $content)
            {
                $this->content = $content;
            }

            public function __toString(): string
            {
                return $this->content;
            }
        };
    }

    #[Given('a twig templating engine')]
    public function aTwigTemplatingEngine(): void
    {
        $this->twig = new class () extends Environment {
            public function __construct()
            {
            }

            public function render($name, array $parameters = []): string
            {
                if (empty($parameters['objectInstance'])) {
                    return 'non-object-view';
                }

                //To avoid to manage templating view for crud
                $final = [];
                $ro = new ReflectionObject($object = $parameters['objectInstance']);
                foreach ($ro->getProperties() as $rp) {
                    if (in_array($rp->getName(), [
                        'activesStates',
                        'calledMethodCache',
                        'callerStatedClassesStack',
                        'callersStack',
                        'classesByStates',
                        'compiledAssertions',
                        'createdAt',
                        'decodedParts',
                        'decodedSanitizedParts',
                        'defaultCallerStatedClassName',
                        'deletedAt',
                        'disableCalledMethodCache',
                        'id',
                        'listAttrAssertions',
                        'loadedStatesCaches',
                        'localeField',
                        'publishedAt',
                        'sanitizedHash',
                        'sanitizedParts',
                        'states',
                        'statesAliasesList',
                        'updatedAt',
                        'currentReflectionClass',
                        'groupsConfigurations',
                        'exportConfigurations',
                        'exportMappings',
                    ])) {
                        continue;
                    }

                    $final[$rp->getName()] = $rp->getValue($object);
                }

                return json_encode($final);
            }
        };
    }

    #[Given('a templating engine')]
    public function aTemplatingEngine(): void
    {
        $this->templating = new readonly class ($this) implements EngineInterface {
            private FeatureContext $context;

            public function __construct(FeatureContext $context)
            {
                $this->context = $context;
            }

            public function render(PromiseInterface $promise, $view, array $parameters = []): EngineInterface
            {
                if ('404-error' === $view) {
                    $promise->fail(new Exception('Error 404', 404));

                    return $this;
                }

                Assert::assertEquals($this->context->templateToCall, $view);

                $keys = [];
                $values = [];
                if (isset($parameters['post']) && $parameters['post'] instanceof Post) {
                    foreach ($parameters['post']->getParts()->toArray() as $key => $value) {
                        $keys[] = '{'.$key.'}';
                        $values[] = $value;
                    }
                } elseif (isset($parameters['postsCollection'])) {
                    $keys[] = '{posts}';
                    $value = '';
                    foreach ($parameters['postsCollection'] as $post) {
                        $value .= $post->getSlug() . ':';
                    }

                    $values[] = trim($value, ':');
                } elseif (isset($parameters['content']) && $parameters['content'] instanceof Content) {
                    foreach ($parameters['content']->getParts()->toArray() as $key => $value) {
                        $keys[] = '{'.$key.'}';
                        $values[] = $value;
                    }
                }

                $result = $this->context->buildResultObject(str_replace($keys, $values, $this->context->templateContent));
                $promise->success($result);

                return $this;
            }

            public function exists($name): void
            {
            }

            public function supports($name): void
            {
            }
        };

        $this->container->set(EngineInterface::class, $this->templating);
    }

    #[Given('a templating engine for sanitized :contentType')]
    public function aTemplatingEngineForSanitizedContent(string $contentType): void
    {
        $this->templating = new readonly class ($this) implements EngineInterface {
            private FeatureContext $context;

            public function __construct(FeatureContext $context)
            {
                $this->context = $context;
            }

            public function render(PromiseInterface $promise, $view, array $parameters = []): EngineInterface
            {
                if ('404-error' === $view) {
                    $promise->fail(new Exception('Error 404', 404));

                    return $this;
                }

                Assert::assertEquals($this->context->templateToCall, $view);

                $keys = [];
                $values = [];
                if (isset($parameters['post']) && $parameters['post'] instanceof Post) {
                    foreach ($parameters['post']->getSanitizedParts('fooBar')->toArray() as $key => $value) {
                        $keys[] = '{'.$key.'}';
                        $values[] = $value;
                    }
                } elseif (isset($parameters['content']) && $parameters['content'] instanceof Content) {
                    foreach ($parameters['content']->getSanitizedParts('fooBar')->toArray() as $key => $value) {
                        $keys[] = '{'.$key.'}';
                        $values[] = $value;
                    }
                }

                $result = $this->context->buildResultObject(str_replace($keys, $values, $this->context->templateContent));
                $promise->success($result);

                return $this;
            }

            public function exists($view): void
            {
            }

            public function supports($view): void
            {
            }
        };

        $this->container->set(EngineInterface::class, $this->templating);
    }

    #[Given('a template :template with :content')]
    public function aTemplateWith(string $template, string $content): void
    {
        $this->templateToCall = $template;
        $this->templateContent = $content;
    }

    #[Given('a Endpoint able to render and serve this template.')]
    public function aEndpointAbleToRenderAndServeThisTemplate(): void
    {
        $this->staticEndPoint = new RecipeEndPoint(
            $this->container->get(RenderStaticContentEndPoint::class),
            $this->container
        );
    }

    #[Then('An object :class must be persisted')]
    public function anObjectMustBePersisted(string $class): void
    {
        Assert::assertNotEmpty($this->createdObjects[$class]);
    }

    private function runSymfony(SFRequest $serverRequest): void
    {
        $this->symfonyKernel->boot();

        $container = $this->symfonyKernel->getContainer();

        $container->set(ObjectManager::class, $this->buildObjectManager());

        if (!$this->apiMode) {
            $container->set('twig', $this->twig);

            $container->set(
                EngineInterface::class,
                new Engine($this->twig)
            );
        } elseif (!$container->initialized(OdmMediaWriter::class)) {
            //The ODM Media writer requires a GridFS repository, not available with the in-memory object manager
            $container->set(OdmMediaWriter::class, new FakeMediaWriter($this));
        }

        $container->get(DatesService::class)->setCurrentDate($this->getCurrentDate());

        $response = $this->symfonyKernel->handle($serverRequest);

        $psrFactory = new PsrHttpFactory(
            new ServerRequestFactory(),
            new StreamFactory(),
            new UploadedFileFactory(),
            new ResponseFactory()
        );

        $this->response = $psrFactory->createResponse($response);

        $this->symfonyKernel->terminate($serverRequest, $response);
    }

    #[When('the client follows the redirection')]
    public function theClientfollowsTheRedirection(): void
    {
        $url = current($this->response->getHeader('location'));
        $serverRequest = SfRequest::create($url, 'GET');

        $this->runSymfony($serverRequest);
    }

    #[Then('the last object updated must be deleted')]
    public function theLastObjectUpdatedMustBeDeleted(): void
    {
        Assert::assertNotEmpty(current($this->updatedObjects)->getDeletedAt());
    }

    #[Then('no object must be deleted')]
    public function noObjectMustBeDeleted(): void
    {
        Assert::assertEmpty($this->updatedObjects);
    }

    #[Then('An object :id must be updated')]
    public function anObjectMustBeUpdated(string $id): void
    {
        Assert::assertNotEmpty($this->updatedObjects[$id]);
    }

    #[Then('It is redirect to :url')]
    public function itIsRedirectTo($url): void
    {
        Assert::assertInstanceOf(ResponseInterface::class, $this->response);
        Assert::assertEquals(302, $this->response->getStatusCode());
        $location = current($this->response->getHeader('location'));

        Assert::assertGreaterThan(0, preg_match("#$url#i", $location));
    }

    #[Then('I should get in the form :body')]
    public function iShouldGetInTheForm(string $body): void
    {
        $expectedBody = json_decode($body, true);

        $actualBody = json_decode((string) $this->response->getBody(), true);

        Assert::assertEquals($expectedBody, $actualBody);
    }

    #[When('Symfony will receive the POST request :url with :body')]
    public function symfonyWillReceiveThePostRequestWith(string $url, $body): void
    {
        $expectedBody = [];
        parse_str((string) $body, $expectedBody);
        $serverRequest = SfRequest::create($url, 'POST', $expectedBody);

        $this->runSymfony($serverRequest);
    }

    #[When('Symfony will receive the DELETE request :url')]
    public function symfonyWillReceiveTheDeleteRequest(string $url): void
    {
        $serverRequest = SfRequest::create($url, 'DELETE', []);

        $this->runSymfony($serverRequest);
    }

    #[When('Symfony will receive the :method request :url with the CSRF token :tokenId')]
    public function symfonyWillReceiveTheRequestWithTheCsrfToken(string $method, string $url, string $tokenId): void
    {
        //The token is stored into the session, and its namespace depends on the main request (`https-` for secured
        //requests) : it is generated with a request to the same url and the same session
        $session = new Session(new MockArraySessionStorage());
        $tokenRequest = SfRequest::create($url, $method);
        $tokenRequest->setSession($session);

        $this->symfonyKernel->boot();
        $testContainer = $this->symfonyKernel->getContainer()->get('test.service_container');
        $requestStack = $testContainer->get('request_stack');
        $requestStack->push($tokenRequest);
        $token = $testContainer->get('security.csrf.token_manager')->getToken($tokenId)->getValue();
        $requestStack->pop();

        //In the query string for `GET` requests (links), in the body for others
        $serverRequest = SfRequest::create($url, $method, ['_token' => $token]);
        $serverRequest->setSession($session);

        $this->runSymfony($serverRequest);
    }

    #[Given('a object of type :class with id :id')]
    public function aObjectOfTypeWithId(string $class, $id): void
    {
        $object = new $class();
        $object->setId($id);

        $this->getObjectRepository($class)->setObject(['id' => $id], $object);
    }

    #[Given('a object of type :class with id :id and :properties')]
    public function aObjectOfTypeWithIdAnd(string $class, $id, $properties): void
    {
        $object = new $class();
        $object->setId($id);

        $ro = new ReflectionObject($object);
        foreach (json_decode((string) $properties, true) as $name => $value) {
            if (!$ro->hasProperty($name)) {
                continue;
            }

            $rp = $ro->getProperty($name);
            $isAccessible = !($rp->isPrivate() || $rp->isProtected());
            if ('environment' === $name && is_string($value)) {
                $value = WebsiteEnvironment::get($value);
            }

            $rp->setValue($object, $value);
        }

        $this->getObjectRepository($class)->setObject(['id' => $id], $object);
    }

    #[Then('no session must be opened')]
    public function noSessionMustBeOpened(): void
    {
        $container = $this->symfonyKernel->getContainer()->get(GetTokenStorageService::class);
        if (!$container->tokenStorage) {
            Assert::fail('The SecurityBundle is not registered in your application.');
        }

        if (null === $token = $container->tokenStorage->getToken()) {
            return;
        }

        Assert::assertEmpty($token->getUser());
    }

    #[Then('a session must be opened')]
    public function aSessionMustBeOpened(): void
    {
        $container = $this->symfonyKernel->getContainer()->get(GetTokenStorageService::class);
        if (!$container->tokenStorage) {
            Assert::fail('The SecurityBundle is not registered in your application.');
        }

        Assert::assertNotEmpty($token = $container->tokenStorage->getToken());
        Assert::assertInstanceOf(PasswordAuthenticatedUser::class, $token->getUser());
    }

    #[Given('a user with password :password')]
    public function aUserWithPassword(string $password): void
    {
        $this->symfonyKernel->boot();

        $object = new User();

        $storedPassword = new StoredPassword();
        $storedPassword->setAlgo(PasswordAuthenticatedUser::class)
            ->setHashedPassword(
                (new SodiumPasswordHasher())->hash($password)
            );

        $object->setId($id = 'userid');
        $object->setEmail('admin@teknoo.software')
            ->setFirstName('ad')
            ->setLastName('min')
            ->setAuthData([$storedPassword]);

        $this->getObjectRepository(User::class)->setObject(['email' => 'admin@teknoo.software'], $object);
    }

    #[Given('an empty locale')]
    public function anEmptyLocale(): void
    {
        $this->locale = '';
    }
}

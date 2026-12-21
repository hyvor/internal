<?php

namespace Hyvor\Internal\Tests\Bundle\Comms;

use Hyvor\Internal\Billing\License\License;
use Hyvor\Internal\Bundle\Comms\CommsEventRegistry;
use Hyvor\Internal\Bundle\Comms\Event\AbstractEvent;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\User\GetMe;
use Hyvor\Internal\Bundle\Comms\Event\ToCore\User\GetMeResponse;
use Hyvor\Internal\Tests\Bundle\Comms\TestEvent\TestEventToCore;
use Hyvor\Internal\Tests\Bundle\Comms\TestEvent\TestEventToCoreResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PropertyInfo\Extractor\PhpStanExtractor;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\PropertyInfo\PropertyInfoExtractor;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\CollectionType;
use Symfony\Component\TypeInfo\Type\CompositeTypeInterface;
use Symfony\Component\TypeInfo\Type\GenericType;
use Symfony\Component\TypeInfo\Type\ObjectType;
use Symfony\Component\TypeInfo\Type\WrappingTypeInterface;

#[CoversClass(CommsEventRegistry::class)]
class CommsEventRegistryTest extends TestCase
{

    public function test_every_event_in_the_bundle_is_registered(): void
    {
        $registry = new CommsEventRegistry();
        $dir = __DIR__ . '/../../../bundle/src/Comms';

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir));
        $found = 0;

        foreach ($files as $file) {
            assert($file instanceof \SplFileInfo);
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relative = substr((string)$file->getRealPath(), strlen((string)realpath($dir)) + 1, -4);
            $class = 'Hyvor\\Internal\\Bundle\\Comms\\' . str_replace('/', '\\', $relative);

            if (!class_exists($class) || !is_subclass_of($class, AbstractEvent::class)) {
                continue;
            }
            if (new \ReflectionClass($class)->isAbstract()) {
                continue;
            }

            $found++;
            $this->assertNotEmpty($registry->nameOf($class));
        }

        $this->assertGreaterThan(10, $found);
        // every registered event is found in the bundle (no stale entries)
        $this->assertSame($found, count($registry->all()));
    }

    public function test_wire_names_are_unique_per_class(): void
    {
        $classes = array_map(fn($e) => $e[0], new CommsEventRegistry()->all());
        $this->assertSame(count($classes), count(array_unique($classes)));
    }

    public function test_lookups(): void
    {
        $registry = new CommsEventRegistry();

        $this->assertSame('get_me', $registry->nameOf(GetMe::class));
        $this->assertSame('get_me', $registry->nameOf(new GetMe('cookie')));
        $this->assertSame(GetMe::class, $registry->eventClassOf('get_me'));
        $this->assertSame(GetMeResponse::class, $registry->responseClassOf('get_me'));
        $this->assertNull($registry->responseClassOf('user_deleted'));
        $this->assertNull($registry->eventClassOf('unknown'));
        $this->assertNull($registry->responseClassOf('unknown'));
    }

    public function test_name_of_unregistered_event(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('is not registered');
        new CommsEventRegistry()->nameOf(TestEventToCore::class);
    }

    public function test_register(): void
    {
        $registry = new CommsEventRegistry();
        $registry->register('test', TestEventToCore::class, TestEventToCoreResponse::class);

        $this->assertSame('test', $registry->nameOf(TestEventToCore::class));
        $this->assertSame(TestEventToCoreResponse::class, $registry->responseClassOf('test'));
        $this->assertContains(TestEventToCore::class, $registry->legacyAllowedClasses());
        $this->assertContains(TestEventToCoreResponse::class, $registry->legacyAllowedClasses());

        // re-registering the same class is fine
        $registry->register('test', TestEventToCore::class, TestEventToCoreResponse::class);
    }

    public function test_cannot_override_registered_name(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('comms event name get_me is already registered');
        new CommsEventRegistry()->register('get_me', TestEventToCore::class);
    }

    /**
     * The legacy unserialize() allowlist must contain every class that can appear in a registered
     * event or response, otherwise legacy messages would fail to unserialize.
     */
    public function test_legacy_allowed_classes_cover_every_reachable_class(): void
    {
        $registry = new CommsEventRegistry();
        $allowed = $registry->legacyAllowedClasses();

        $reflectionExtractor = new ReflectionExtractor();
        $propertyInfo = new PropertyInfoExtractor(
            typeExtractors: [new PhpStanExtractor(), $reflectionExtractor],
        );

        $reachable = [];
        $queue = [];
        foreach ($registry->all() as [$eventClass, $responseClass]) {
            $queue[] = $eventClass;
            if ($responseClass !== null) {
                $queue[] = $responseClass;
            }
        }

        while ($class = array_shift($queue)) {
            if (isset($reachable[$class])) {
                continue;
            }
            $reachable[$class] = true;

            $reflection = new \ReflectionClass($class);
            if ($reflection->isEnum() || $class === \DateTimeImmutable::class) {
                continue;
            }

            foreach ($this->properties($reflection) as $property) {
                if ($property->getDeclaringClass()->getName() === AbstractEvent::class) {
                    continue; // response and error are not serialized with the event
                }
                $type = $propertyInfo->getType($property->getDeclaringClass()->getName(), $property->getName());
                if ($type === null) {
                    continue;
                }
                foreach ($this->classesIn($type) as $nested) {
                    if ($nested === License::class) {
                        continue; // abstract, concrete licenses are added from Component::license()
                    }
                    $queue[] = $nested;
                }
            }
        }

        foreach (array_keys($reachable) as $class) {
            $this->assertContains($class, $allowed, "$class is reachable but not in the legacy allowlist");
        }
    }

    /**
     * @param \ReflectionClass<object> $reflection
     * @return \ReflectionProperty[]
     */
    private function properties(\ReflectionClass $reflection): array
    {
        $properties = [];
        do {
            foreach ($reflection->getProperties() as $property) {
                if (!$property->isStatic()) {
                    $properties[] = $property;
                }
            }
        } while ($reflection = $reflection->getParentClass());
        return $properties;
    }

    /**
     * @param Type<mixed> $type
     * @return list<class-string>
     */
    private function classesIn(Type $type): array
    {
        if ($type instanceof ObjectType) {
            return [$type->getClassName()];
        }

        if ($type instanceof CollectionType) {
            return $this->classesIn($type->getCollectionValueType());
        }

        $classes = [];

        if ($type instanceof GenericType) {
            foreach ($type->getVariableTypes() as $variableType) {
                $classes = [...$classes, ...$this->classesIn($variableType)];
            }
        }

        if ($type instanceof CompositeTypeInterface) {
            foreach ($type->getTypes() as $inner) {
                $classes = [...$classes, ...$this->classesIn($inner)];
            }
        } elseif ($type instanceof WrappingTypeInterface) {
            $classes = [...$classes, ...$this->classesIn($type->getWrappedType())];
        }

        return $classes;
    }

}

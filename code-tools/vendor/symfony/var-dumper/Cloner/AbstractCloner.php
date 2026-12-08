<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Cloner;

use Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\Caster;
use Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Exception\ThrowingCasterException;
/**
 * AbstractCloner implements a generic caster mechanism for objects and resources.
 *
 * @author Nicolas Grekas <p@tchwork.com>
 */
abstract class AbstractCloner implements ClonerInterface
{
    public static $defaultCasters = ['__PHP_Incomplete_Class' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\Caster', 'castPhpIncompleteClass'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\CutStub' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\StubCaster', 'castStub'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\CutArrayStub' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\StubCaster', 'castCutArray'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ConstStub' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\StubCaster', 'castStub'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\EnumStub' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\StubCaster', 'castEnum'], 'Fiber' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\FiberCaster', 'castFiber'], 'Closure' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ReflectionCaster', 'castClosure'], 'Generator' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ReflectionCaster', 'castGenerator'], 'ReflectionType' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ReflectionCaster', 'castType'], 'ReflectionAttribute' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ReflectionCaster', 'castAttribute'], 'ReflectionGenerator' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ReflectionCaster', 'castReflectionGenerator'], 'ReflectionClass' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ReflectionCaster', 'castClass'], 'ReflectionClassConstant' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ReflectionCaster', 'castClassConstant'], 'ReflectionFunctionAbstract' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ReflectionCaster', 'castFunctionAbstract'], 'ReflectionMethod' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ReflectionCaster', 'castMethod'], 'ReflectionParameter' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ReflectionCaster', 'castParameter'], 'ReflectionProperty' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ReflectionCaster', 'castProperty'], 'ReflectionReference' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ReflectionCaster', 'castReference'], 'ReflectionExtension' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ReflectionCaster', 'castExtension'], 'ReflectionZendExtension' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ReflectionCaster', 'castZendExtension'], 'Easy_MCP_AI_Code_Tools\Vendor\Doctrine\Common\Persistence\ObjectManager' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\StubCaster', 'cutInternals'], 'Easy_MCP_AI_Code_Tools\Vendor\Doctrine\Common\Proxy\Proxy' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DoctrineCaster', 'castCommonProxy'], 'Easy_MCP_AI_Code_Tools\Vendor\Doctrine\ORM\Proxy\Proxy' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DoctrineCaster', 'castOrmProxy'], 'Easy_MCP_AI_Code_Tools\Vendor\Doctrine\ORM\PersistentCollection' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DoctrineCaster', 'castPersistentCollection'], 'Easy_MCP_AI_Code_Tools\Vendor\Doctrine\Persistence\ObjectManager' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\StubCaster', 'cutInternals'], 'DOMException' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castException'], 'DOMStringList' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castLength'], 'DOMNameList' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castLength'], 'DOMImplementation' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castImplementation'], 'DOMImplementationList' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castLength'], 'DOMNode' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castNode'], 'DOMNameSpaceNode' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castNameSpaceNode'], 'DOMDocument' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castDocument'], 'DOMNodeList' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castLength'], 'DOMNamedNodeMap' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castLength'], 'DOMCharacterData' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castCharacterData'], 'DOMAttr' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castAttr'], 'DOMElement' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castElement'], 'DOMText' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castText'], 'DOMTypeinfo' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castTypeinfo'], 'DOMDomError' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castDomError'], 'DOMLocator' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castLocator'], 'DOMDocumentType' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castDocumentType'], 'DOMNotation' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castNotation'], 'DOMEntity' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castEntity'], 'DOMProcessingInstruction' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castProcessingInstruction'], 'DOMXPath' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DOMCaster', 'castXPath'], 'XMLReader' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\XmlReaderCaster', 'castXmlReader'], 'ErrorException' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ExceptionCaster', 'castErrorException'], 'Exception' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ExceptionCaster', 'castException'], 'Error' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ExceptionCaster', 'castError'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Bridge\Monolog\Logger' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\StubCaster', 'cutInternals'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\DependencyInjection\ContainerInterface' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\StubCaster', 'cutInternals'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\EventDispatcher\EventDispatcherInterface' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\StubCaster', 'cutInternals'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\HttpClient\AmpHttpClient' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\SymfonyCaster', 'castHttpClient'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\HttpClient\CurlHttpClient' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\SymfonyCaster', 'castHttpClient'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\HttpClient\NativeHttpClient' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\SymfonyCaster', 'castHttpClient'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\HttpClient\Response\AmpResponse' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\SymfonyCaster', 'castHttpClientResponse'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\HttpClient\Response\CurlResponse' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\SymfonyCaster', 'castHttpClientResponse'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\HttpClient\Response\NativeResponse' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\SymfonyCaster', 'castHttpClientResponse'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\HttpFoundation\Request' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\SymfonyCaster', 'castRequest'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\Uid\Ulid' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\SymfonyCaster', 'castUlid'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\Uid\Uuid' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\SymfonyCaster', 'castUuid'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Exception\ThrowingCasterException' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ExceptionCaster', 'castThrowingCasterException'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\TraceStub' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ExceptionCaster', 'castTraceStub'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\FrameStub' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ExceptionCaster', 'castFrameStub'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Cloner\AbstractCloner' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\StubCaster', 'cutInternals'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\ErrorHandler\Exception\SilencedErrorContext' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ExceptionCaster', 'castSilencedErrorContext'], 'Easy_MCP_AI_Code_Tools\Vendor\Imagine\Image\ImageInterface' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ImagineCaster', 'castImage'], 'Easy_MCP_AI_Code_Tools\Vendor\Ramsey\Uuid\UuidInterface' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\UuidCaster', 'castRamseyUuid'], 'Easy_MCP_AI_Code_Tools\Vendor\ProxyManager\Proxy\ProxyInterface' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ProxyManagerCaster', 'castProxy'], 'PHPUnit_Framework_MockObject_MockObject' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\StubCaster', 'cutInternals'], 'Easy_MCP_AI_Code_Tools\Vendor\PHPUnit\Framework\MockObject\MockObject' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\StubCaster', 'cutInternals'], 'Easy_MCP_AI_Code_Tools\Vendor\PHPUnit\Framework\MockObject\Stub' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\StubCaster', 'cutInternals'], 'Easy_MCP_AI_Code_Tools\Vendor\Prophecy\Prophecy\ProphecySubjectInterface' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\StubCaster', 'cutInternals'], 'Easy_MCP_AI_Code_Tools\Vendor\Mockery\MockInterface' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\StubCaster', 'cutInternals'], 'PDO' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\PdoCaster', 'castPdo'], 'PDOStatement' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\PdoCaster', 'castPdoStatement'], 'AMQPConnection' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\AmqpCaster', 'castConnection'], 'AMQPChannel' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\AmqpCaster', 'castChannel'], 'AMQPQueue' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\AmqpCaster', 'castQueue'], 'AMQPExchange' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\AmqpCaster', 'castExchange'], 'AMQPEnvelope' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\AmqpCaster', 'castEnvelope'], 'ArrayObject' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\SplCaster', 'castArrayObject'], 'ArrayIterator' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\SplCaster', 'castArrayIterator'], 'SplDoublyLinkedList' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\SplCaster', 'castDoublyLinkedList'], 'SplFileInfo' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\SplCaster', 'castFileInfo'], 'SplFileObject' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\SplCaster', 'castFileObject'], 'SplHeap' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\SplCaster', 'castHeap'], 'SplObjectStorage' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\SplCaster', 'castObjectStorage'], 'SplPriorityQueue' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\SplCaster', 'castHeap'], 'OuterIterator' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\SplCaster', 'castOuterIterator'], 'WeakReference' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\SplCaster', 'castWeakReference'], 'Redis' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\RedisCaster', 'castRedis'], 'RedisArray' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\RedisCaster', 'castRedisArray'], 'RedisCluster' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\RedisCaster', 'castRedisCluster'], 'DateTimeInterface' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DateCaster', 'castDateTime'], 'DateInterval' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DateCaster', 'castInterval'], 'DateTimeZone' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DateCaster', 'castTimeZone'], 'DatePeriod' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DateCaster', 'castPeriod'], 'GMP' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\GmpCaster', 'castGmp'], 'MessageFormatter' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\IntlCaster', 'castMessageFormatter'], 'NumberFormatter' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\IntlCaster', 'castNumberFormatter'], 'IntlTimeZone' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\IntlCaster', 'castIntlTimeZone'], 'IntlCalendar' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\IntlCaster', 'castIntlCalendar'], 'IntlDateFormatter' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\IntlCaster', 'castIntlDateFormatter'], 'Memcached' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\MemcachedCaster', 'castMemcached'], 'Easy_MCP_AI_Code_Tools\Vendor\Ds\Collection' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DsCaster', 'castCollection'], 'Easy_MCP_AI_Code_Tools\Vendor\Ds\Map' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DsCaster', 'castMap'], 'Easy_MCP_AI_Code_Tools\Vendor\Ds\Pair' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DsCaster', 'castPair'], 'Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DsPairStub' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\DsCaster', 'castPairStub'], 'mysqli_driver' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\MysqliCaster', 'castMysqliDriver'], 'CurlHandle' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ResourceCaster', 'castCurl'], ':curl' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ResourceCaster', 'castCurl'], ':dba' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ResourceCaster', 'castDba'], ':dba persistent' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ResourceCaster', 'castDba'], 'GdImage' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ResourceCaster', 'castGd'], ':gd' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ResourceCaster', 'castGd'], ':mysql link' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ResourceCaster', 'castMysqlLink'], ':pgsql large object' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\PgSqlCaster', 'castLargeObject'], ':pgsql link' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\PgSqlCaster', 'castLink'], ':pgsql link persistent' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\PgSqlCaster', 'castLink'], ':pgsql result' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\PgSqlCaster', 'castResult'], ':process' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ResourceCaster', 'castProcess'], ':stream' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ResourceCaster', 'castStream'], 'OpenSSLCertificate' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ResourceCaster', 'castOpensslX509'], ':OpenSSL X.509' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ResourceCaster', 'castOpensslX509'], ':persistent stream' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ResourceCaster', 'castStream'], ':stream-context' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\ResourceCaster', 'castStreamContext'], 'XmlParser' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\XmlResourceCaster', 'castXml'], ':xml' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\XmlResourceCaster', 'castXml'], 'RdKafka' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\RdKafkaCaster', 'castRdKafka'], 'Easy_MCP_AI_Code_Tools\Vendor\RdKafka\Conf' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\RdKafkaCaster', 'castConf'], 'Easy_MCP_AI_Code_Tools\Vendor\RdKafka\KafkaConsumer' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\RdKafkaCaster', 'castKafkaConsumer'], 'Easy_MCP_AI_Code_Tools\Vendor\RdKafka\Metadata\Broker' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\RdKafkaCaster', 'castBrokerMetadata'], 'Easy_MCP_AI_Code_Tools\Vendor\RdKafka\Metadata\Collection' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\RdKafkaCaster', 'castCollectionMetadata'], 'Easy_MCP_AI_Code_Tools\Vendor\RdKafka\Metadata\Partition' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\RdKafkaCaster', 'castPartitionMetadata'], 'Easy_MCP_AI_Code_Tools\Vendor\RdKafka\Metadata\Topic' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\RdKafkaCaster', 'castTopicMetadata'], 'Easy_MCP_AI_Code_Tools\Vendor\RdKafka\Message' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\RdKafkaCaster', 'castMessage'], 'Easy_MCP_AI_Code_Tools\Vendor\RdKafka\Topic' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\RdKafkaCaster', 'castTopic'], 'Easy_MCP_AI_Code_Tools\Vendor\RdKafka\TopicPartition' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\RdKafkaCaster', 'castTopicPartition'], 'Easy_MCP_AI_Code_Tools\Vendor\RdKafka\TopicConf' => ['Easy_MCP_AI_Code_Tools\Vendor\Symfony\Component\VarDumper\Caster\RdKafkaCaster', 'castTopicConf']];
    protected $maxItems = 2500;
    protected $maxString = -1;
    protected $minDepth = 1;
    /**
     * @var array<string, list<callable>>
     */
    private $casters = [];
    /**
     * @var callable|null
     */
    private $prevErrorHandler;
    private $classInfo = [];
    private $filter = 0;
    /**
     * @param callable[]|null $casters A map of casters
     *
     * @see addCasters
     */
    public function __construct(?array $casters = null)
    {
        if (null === $casters) {
            $casters = static::$defaultCasters;
        }
        $this->addCasters($casters);
    }
    /**
     * Adds casters for resources and objects.
     *
     * Maps resources or objects types to a callback.
     * Types are in the key, with a callable caster for value.
     * Resource types are to be prefixed with a `:`,
     * see e.g. static::$defaultCasters.
     *
     * @param callable[] $casters A map of casters
     */
    public function addCasters(array $casters)
    {
        foreach ($casters as $type => $callback) {
            $this->casters[$type][] = $callback;
        }
    }
    /**
     * Sets the maximum number of items to clone past the minimum depth in nested structures.
     */
    public function setMaxItems(int $maxItems)
    {
        $this->maxItems = $maxItems;
    }
    /**
     * Sets the maximum cloned length for strings.
     */
    public function setMaxString(int $maxString)
    {
        $this->maxString = $maxString;
    }
    /**
     * Sets the minimum tree depth where we are guaranteed to clone all the items.  After this
     * depth is reached, only setMaxItems items will be cloned.
     */
    public function setMinDepth(int $minDepth)
    {
        $this->minDepth = $minDepth;
    }
    /**
     * Clones a PHP variable.
     *
     * @param mixed $var    Any PHP variable
     * @param int   $filter A bit field of Caster::EXCLUDE_* constants
     *
     * @return Data
     */
    public function cloneVar($var, int $filter = 0)
    {
        $this->prevErrorHandler = set_error_handler(function ($type, $msg, $file, $line, $context = []) {
            if (\E_RECOVERABLE_ERROR === $type || \E_USER_ERROR === $type) {
                // Cloner never dies
                throw new \ErrorException($msg, 0, $type, $file, $line);
            }
            if ($this->prevErrorHandler) {
                return ($this->prevErrorHandler)($type, $msg, $file, $line, $context);
            }
            return \false;
        });
        $this->filter = $filter;
        if ($gc = gc_enabled()) {
            gc_disable();
        }
        try {
            return new Data($this->doClone($var));
        } finally {
            if ($gc) {
                gc_enable();
            }
            restore_error_handler();
            $this->prevErrorHandler = null;
        }
    }
    /**
     * Effectively clones the PHP variable.
     *
     * @param mixed $var Any PHP variable
     *
     * @return array
     */
    abstract protected function doClone($var);
    /**
     * Casts an object to an array representation.
     *
     * @param bool $isNested True if the object is nested in the dumped structure
     *
     * @return array
     */
    protected function castObject(Stub $stub, bool $isNested)
    {
        $obj = $stub->value;
        $class = $stub->class;
        if (\PHP_VERSION_ID < 80000 ? "\x00" === ($class[15] ?? null) : str_contains($class, "@anonymous\x00")) {
            $stub->class = get_debug_type($obj);
        }
        if (isset($this->classInfo[$class])) {
            [$i, $parents, $hasDebugInfo, $fileInfo] = $this->classInfo[$class];
        } else {
            $i = 2;
            $parents = [$class];
            $hasDebugInfo = method_exists($class, '__debugInfo');
            foreach (class_parents($class) as $p) {
                $parents[] = $p;
                ++$i;
            }
            foreach (class_implements($class) as $p) {
                $parents[] = $p;
                ++$i;
            }
            $parents[] = '*';
            $r = new \ReflectionClass($class);
            $fileInfo = $r->isInternal() || $r->isSubclassOf(Stub::class) ? [] : ['file' => $r->getFileName(), 'line' => $r->getStartLine()];
            $this->classInfo[$class] = [$i, $parents, $hasDebugInfo, $fileInfo];
        }
        $stub->attr += $fileInfo;
        $a = Caster::castObject($obj, $class, $hasDebugInfo, $stub->class);
        try {
            while ($i--) {
                if (!empty($this->casters[$p = $parents[$i]])) {
                    foreach ($this->casters[$p] as $callback) {
                        $a = $callback($obj, $a, $stub, $isNested, $this->filter);
                    }
                }
            }
        } catch (\Exception $e) {
            $a = [(Stub::TYPE_OBJECT === $stub->type ? Caster::PREFIX_VIRTUAL : '') . '⚠' => new ThrowingCasterException($e)] + $a;
        }
        return $a;
    }
    /**
     * Casts a resource to an array representation.
     *
     * @param bool $isNested True if the object is nested in the dumped structure
     *
     * @return array
     */
    protected function castResource(Stub $stub, bool $isNested)
    {
        $a = [];
        $res = $stub->value;
        $type = $stub->class;
        try {
            if (!empty($this->casters[':' . $type])) {
                foreach ($this->casters[':' . $type] as $callback) {
                    $a = $callback($res, $a, $stub, $isNested, $this->filter);
                }
            }
        } catch (\Exception $e) {
            $a = [(Stub::TYPE_OBJECT === $stub->type ? Caster::PREFIX_VIRTUAL : '') . '⚠' => new ThrowingCasterException($e)] + $a;
        }
        return $a;
    }
}

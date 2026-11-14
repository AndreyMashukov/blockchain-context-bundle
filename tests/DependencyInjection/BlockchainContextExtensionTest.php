<?php

declare(strict_types=1);

namespace Amashukov\BlockchainContextBundle\Tests\DependencyInjection;

use Amashukov\BlockchainContextBundle\DependencyInjection\BlockchainContextExtension;
use Amashukov\BlockchainContextBundle\Service\Bitcoin\BitcoinRpcClient;
use Amashukov\BlockchainContextBundle\Service\Finality\ConfirmationCounterRegistry;
use Amashukov\BlockchainContextBundle\Service\PrivKeyEncrypter;
use Amashukov\BlockchainContextBundle\Service\SignatureVerifier;
use Amashukov\BlockchainContextBundle\Service\TxBuilder\AllowanceResettingErc20DepositTxBuilder;
use Amashukov\BlockchainContextBundle\Service\TxBuilder\Erc20DepositTxBuilder;
use Amashukov\BlockchainContextBundle\Service\TxBuilder\DepositTxBuilderChain;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class BlockchainContextExtensionTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private function config(): array
    {
        return [
            'eth' => [
                'rpc_url'            => 'http://rpc-proxy:9999',
                'chain_id'           => 11155111,
                'wallet_private_key' => str_repeat('1', 64),
                'usdt_token_address' => '0xdAC17F958D2ee523a2206206994597C13D831ec7',
                'explorer'           => 'https://etherscan.io',
            ],
            'ton' => [
                'enabled'           => false,
                'toncenter_api_key' => 'k',
                'wallet_mnemonic'   => '',
                'bridge_contract'   => 'EQbridge',
                'finality_polls'    => 3,
            ],
            'bitcoin' => [
                'rpc_url'         => 'http://bitcoin-node:8332/wallet/test_wallet',
                'rpc_user'        => 'rpc-user',
                'rpc_password'    => 'rpc-password',
                'timeout_seconds' => 15,
            ],
            'deposit_wallet_encryption_key' => base64_encode(str_repeat("\x00", 32)),
        ];
    }

    private function load(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        (new BlockchainContextExtension())->load([$this->config()], $container);

        return $container;
    }

    public function testConfigValuesBecomeContainerParameters(): void
    {
        $container = $this->load();

        self::assertSame('http://rpc-proxy:9999', $container->getParameter('blockchain_context.eth.rpc_url'));
        self::assertSame(11155111, $container->getParameter('blockchain_context.eth.chain_id'));
        self::assertTrue($container->getParameter('blockchain_context.eth.enabled'));
        self::assertSame(3, $container->getParameter('blockchain_context.ton.finality_polls'));
        self::assertSame('EQbridge', $container->getParameter('blockchain_context.ton.bridge_contract'));
        self::assertFalse($container->getParameter('blockchain_context.ton.enabled'));
        self::assertSame('http://bitcoin-node:8332/wallet/test_wallet', $container->getParameter('blockchain_context.bitcoin.rpc_url'));
        self::assertSame(15, $container->getParameter('blockchain_context.bitcoin.timeout_seconds'));
    }

    public function testDefaultsApplyWhenHostOmitsConfig(): void
    {
        $container = new ContainerBuilder();
        (new BlockchainContextExtension())->load([], $container);

        self::assertSame('', $container->getParameter('blockchain_context.eth.rpc_url'));
        self::assertSame(0, $container->getParameter('blockchain_context.eth.chain_id'));
        self::assertSame(0, $container->getParameter('blockchain_context.ton.finality_polls'));
        self::assertSame('https://tonscan.org', $container->getParameter('blockchain_context.ton.explorer'));
        self::assertSame(60, $container->getParameter('blockchain_context.ton.timeout_seconds'));
        self::assertSame(60, $container->getParameter('blockchain_context.ton.connect_timeout_seconds'));
        self::assertTrue($container->getParameter('blockchain_context.eth.enabled'));
        self::assertTrue($container->getParameter('blockchain_context.ton.enabled'));
        self::assertSame('', $container->getParameter('blockchain_context.bitcoin.rpc_url'));
        self::assertSame(30, $container->getParameter('blockchain_context.bitcoin.timeout_seconds'));
        self::assertSame('https://mempool.space', $container->getParameter('blockchain_context.bitcoin.explorer'));
    }

    public function testBitcoinTimeoutAcceptsAnEnvironmentPlaceholder(): void
    {
        $container = new ContainerBuilder();
        (new BlockchainContextExtension())->load([
            [
                'bitcoin' => [
                    'timeout_seconds' => 'env_4f3c1a0b_BITCOIN_RPC_TIMEOUT_SECONDS_5d76eaa4',
                ],
            ],
        ], $container);

        self::assertSame(
            'env_4f3c1a0b_BITCOIN_RPC_TIMEOUT_SECONDS_5d76eaa4',
            $container->getParameter('blockchain_context.bitcoin.timeout_seconds'),
        );
    }

    public function testTonTimeoutsAcceptEnvironmentPlaceholders(): void
    {
        $container = new ContainerBuilder();
        (new BlockchainContextExtension())->load([
            [
                'ton' => [
                    'timeout_seconds'         => 'env_7a1b2c3d_TON_HTTP_TIMEOUT_SECONDS_8e9f0a1b',
                    'connect_timeout_seconds' => 'env_2b3c4d5e_TON_HTTP_CONNECT_TIMEOUT_SECONDS_6f7a8b9c',
                ],
            ],
        ], $container);

        self::assertSame('env_7a1b2c3d_TON_HTTP_TIMEOUT_SECONDS_8e9f0a1b', $container->getParameter('blockchain_context.ton.timeout_seconds'));
        self::assertSame('env_2b3c4d5e_TON_HTTP_CONNECT_TIMEOUT_SECONDS_6f7a8b9c', $container->getParameter('blockchain_context.ton.connect_timeout_seconds'));
    }

    public function testCoreServicesAreRegistered(): void
    {
        $container = $this->load();

        self::assertTrue($container->hasDefinition(SignatureVerifier::class));
        self::assertTrue($container->hasDefinition(PrivKeyEncrypter::class));
        self::assertTrue($container->hasDefinition(BitcoinRpcClient::class));
    }

    public function testTheAllowanceResettingBuilderIsLeftToTheHost(): void
    {
        $container = $this->load();

        $decorator = $container->getDefinition(AllowanceResettingErc20DepositTxBuilder::class);

        self::assertFalse($container->getDefinition(Erc20DepositTxBuilder::class)->isAbstract());
        self::assertTrue($decorator->hasTag('container.excluded'));
        self::assertTrue($decorator->isAbstract());
    }

    public function testPrivKeyEncrypterMasterKeyBoundToConfigParameter(): void
    {
        $container = $this->load();

        self::assertSame(
            '%blockchain_context.deposit_wallet_encryption_key%',
            $container->getDefinition(PrivKeyEncrypter::class)->getArgument('$masterKeyB64'),
        );
    }

    public function testTaggedIteratorChainsWiredToBundleTags(): void
    {
        $container = $this->load();

        $builders = $container->getDefinition(DepositTxBuilderChain::class)->getArgument('$builders');
        if (!$builders instanceof TaggedIteratorArgument) {
            self::fail('DepositTxBuilderChain $builders must be a tagged iterator');
        }
        self::assertSame('blockchain_context.deposit_tx_builder', $builders->getTag());

        $counters = $container->getDefinition(ConfirmationCounterRegistry::class)->getArgument('$counters');
        if (!$counters instanceof TaggedIteratorArgument) {
            self::fail('ConfirmationCounterRegistry $counters must be a tagged iterator');
        }
        self::assertSame('blockchain_context.confirmation_counter', $counters->getTag());
    }
}

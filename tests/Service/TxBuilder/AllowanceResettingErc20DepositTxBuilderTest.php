<?php

declare(strict_types=1);

namespace Amashukov\BlockchainContextBundle\Tests\Service\TxBuilder;

use Amashukov\BlockchainContextBundle\Service\TxBuilder\AllowanceResettingErc20DepositTxBuilder;
use Amashukov\BlockchainContextBundle\Service\TxBuilder\DepositTxBuilderInterface;
use Amashukov\BlockchainContextBundle\Service\TxBuilder\DepositTxOrderView;
use Amashukov\BlockchainContextBundle\Service\TxBuilder\DepositTxPayload;
use Amashukov\BlockchainContextBundle\Service\TxBuilder\DepositTxStep;
use Amashukov\BlockchainContextBundle\Service\TxBuilder\Erc20AllowanceResetEncoderInterface;
use Amashukov\BlockchainContextBundle\Service\TxBuilder\SignerInterface;
use Amashukov\BlockchainContextBundle\Service\TxBuilder\VaultInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AllowanceResettingErc20DepositTxBuilder::class)]
final class AllowanceResettingErc20DepositTxBuilderTest extends TestCase
{
    private const array APPROVE = ['to' => '0xtoken', 'data' => '0xapprove', 'value' => '0x0', 'chainId' => '0x1'];

    private const array RESET = ['to' => '0xtoken', 'data' => '0xreset', 'value' => '0x0', 'chainId' => '0x1'];

    private const array DEPOSIT = ['to' => '0xvault', 'data' => '0xdeposit', 'value' => '0x0', 'chainId' => '0x1'];

    public function testANonZeroAllowanceIsResetBeforeTheApprove(): void
    {
        $step = $this->builder(new DepositTxStep('evm-approve', 'Approve 100 USDT spending', self::APPROVE, false), zero: false)
            ->nextStep($this->order(), $this->signer());

        self::assertSame('evm-approve-reset', $step->kind);
        self::assertSame('Reset USDT spending allowance', $step->buttonLabel);
        self::assertSame(self::RESET, $step->tx);
    }

    public function testAZeroAllowanceKeepsTheInnerApprove(): void
    {
        $inner = new DepositTxStep('evm-approve', 'Approve 100 USDT spending', self::APPROVE, false);

        self::assertSame($inner, $this->builder($inner, zero: true)->nextStep($this->order(), $this->signer()));
    }

    public function testADepositStepIsPassedThroughWithoutReadingTheAllowance(): void
    {
        $inner = new DepositTxStep('evm-deposit-erc20', 'Deposit 100 USDT to bridge', self::DEPOSIT, false);
        $reset = $this->createMock(Erc20AllowanceResetEncoderInterface::class);
        $reset->expects(self::never())->method('allowanceIsZero');

        $builder = new AllowanceResettingErc20DepositTxBuilder($this->inner($inner), $reset);

        self::assertSame($inner, $builder->nextStep($this->order(), $this->signer()));
    }

    public function testSupportsAndBuildAreTheInnerBuilders(): void
    {
        $payload = new DepositTxPayload('evm-erc20', ['approve' => self::APPROVE, 'deposit' => self::DEPOSIT]);
        $inner   = $this->createStub(DepositTxBuilderInterface::class);
        $inner->method('supports')->willReturnCallback(static fn(string $chain): bool => 'usdt_erc20' === $chain);
        $inner->method('build')->willReturn($payload);

        $builder = new AllowanceResettingErc20DepositTxBuilder($inner, $this->createStub(Erc20AllowanceResetEncoderInterface::class));

        self::assertTrue($builder->supports('usdt_erc20'));
        self::assertFalse($builder->supports('eth'));
        self::assertSame($payload, $builder->build($this->order()));
    }

    private function builder(DepositTxStep $inner, bool $zero): AllowanceResettingErc20DepositTxBuilder
    {
        $reset = $this->createStub(Erc20AllowanceResetEncoderInterface::class);
        $reset->method('allowanceIsZero')->willReturn($zero);
        $reset->method('erc20ApproveReset')->willReturn(self::RESET);

        return new AllowanceResettingErc20DepositTxBuilder($this->inner($inner), $reset);
    }

    private function inner(DepositTxStep $step): DepositTxBuilderInterface
    {
        $inner = $this->createStub(DepositTxBuilderInterface::class);
        $inner->method('supports')->willReturn(true);
        $inner->method('nextStep')->willReturn($step);

        return $inner;
    }

    private function signer(): SignerInterface
    {
        return new readonly class implements SignerInterface {
            public function getAddress(): string
            {
                return '0xaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
            }
        };
    }

    private function order(): DepositTxOrderView
    {
        $vault = new readonly class implements VaultInterface {
            public function getAddress(): string
            {
                return '0xvault';
            }
        };

        return new readonly class ($vault) implements DepositTxOrderView {
            public function __construct(private VaultInterface $vault) {}

            public function getId(): int
            {
                return 1;
            }

            public function getOrderId(): string
            {
                return '00000000-0000-0000-0000-000000000001';
            }

            public function getFromChain(): string
            {
                return 'usdt_erc20';
            }

            public function getDepositAddress(): ?string
            {
                return null;
            }

            public function getFromAmount(): string
            {
                return '100';
            }

            public function getDepositMemo(): ?string
            {
                return null;
            }

            public function getVault(): VaultInterface
            {
                return $this->vault;
            }
        };
    }
}

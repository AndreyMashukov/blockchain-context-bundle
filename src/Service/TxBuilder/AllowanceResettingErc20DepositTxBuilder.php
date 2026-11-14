<?php

declare(strict_types=1);

namespace Amashukov\BlockchainContextBundle\Service\TxBuilder;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

#[Exclude]
final readonly class AllowanceResettingErc20DepositTxBuilder implements DepositTxBuilderInterface
{
    public function __construct(
        private DepositTxBuilderInterface $inner,
        private Erc20AllowanceResetEncoderInterface $reset,
    ) {}

    public function supports(string $chain): bool
    {
        return $this->inner->supports($chain);
    }

    public function build(DepositTxOrderView $order): DepositTxPayload
    {
        return $this->inner->build($order);
    }

    public function nextStep(DepositTxOrderView $order, SignerInterface $signer): DepositTxStep
    {
        $step  = $this->inner->nextStep($order, $signer);
        $vault = $order->getVault()->getAddress();

        if ('evm-approve' !== $step->kind || $this->reset->allowanceIsZero($order, $vault, $signer)) {
            return $step;
        }

        return new DepositTxStep(
            kind: 'evm-approve-reset',
            buttonLabel: 'Reset USDT spending allowance',
            tx: $this->reset->erc20ApproveReset($order, $vault),
            done: false,
        );
    }
}

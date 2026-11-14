<?php

declare(strict_types=1);

namespace Amashukov\BlockchainContextBundle\Service\TxBuilder;

interface Erc20AllowanceResetEncoderInterface
{
    /**
     * Sets the vault allowance back to zero. Tokens such as USDT revert an approve that changes a non-zero allowance to another non-zero value.
     *
     * @return array<string, mixed> EVM tx shape {to, data, value, chainId}
     */
    public function erc20ApproveReset(DepositTxOrderView $order, string $vault): array;

    /**
     * True only when the vault allowance is known to be zero; an allowance that cannot be read is not zero.
     */
    public function allowanceIsZero(DepositTxOrderView $order, string $vault, SignerInterface $signer): bool;
}

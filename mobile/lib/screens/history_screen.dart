import 'package:flutter/material.dart';

import '../demo_controller.dart';
import '../format.dart';
import '../models.dart';
import '../theme.dart';
import '../widgets.dart';

class HistoryScreen extends StatelessWidget {
  const HistoryScreen({super.key, required this.c});

  final DemoController c;

  @override
  Widget build(BuildContext context) {
    final trades = c.tradesNewestFirst;
    if (trades.isEmpty) {
      return const Center(child: Text('No trades yet', style: TextStyle(color: AppColors.muted)));
    }
    return ListView.separated(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
      itemCount: trades.length + 1,
      separatorBuilder: (_, __) => const SizedBox(height: 12),
      itemBuilder: (context, i) {
        if (i == trades.length) {
          return const PaperBanner(text: 'Paper trades on live market prices. TEST trades were forced to demonstrate the trade lifecycle.');
        }
        final t = trades[i];
        return _TradeCard(
          t: t,
          onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => TradeDetailScreen(t: t))),
        );
      },
    );
  }
}

class _TradeCard extends StatelessWidget {
  const _TradeCard({required this.t, required this.onTap});

  final Trade t;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final pnlColor = t.netPnlUsd >= 0 ? AppColors.green : AppColors.red;
    return AppCard(
      onTap: onTap,
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(children: [
          Text(t.pair, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
          const SizedBox(width: 10),
          SidePill(t.side),
          const Spacer(),
          if (t.isTest) const Tag('TEST'),
          const SizedBox(width: 6),
          const Icon(Icons.chevron_right, color: AppColors.muted),
        ]),
        const SizedBox(height: 4),
        Text(t.instrument, style: const TextStyle(color: AppColors.muted, fontSize: 12.5)),
        const SizedBox(height: 12),
        Row(children: [
          Expanded(child: _Cell('Amount', usd(t.entryCostUsd))),
          Expanded(child: _Cell('Entry', btc(t.entryPriceBtc))),
          Expanded(child: _Cell('Exit', btc(t.exitPriceBtc))),
        ]),
        const SizedBox(height: 10),
        Row(children: [
          Expanded(child: _Cell('Opened', timeMs(t.entryFillMs))),
          Expanded(child: _Cell('Closed', timeMs(t.exitFillMs))),
          Expanded(child: _Cell('Held', duration(t.holdingMs))),
        ]),
        const Divider(height: 26, color: AppColors.border),
        Row(children: [
          Text(label(t.exitReason), style: const TextStyle(color: AppColors.muted, fontSize: 12.5)),
          const SizedBox(width: 8),
          Text('· fees ${usd(t.feesUsd)}', style: const TextStyle(color: AppColors.muted, fontSize: 12.5)),
          const Spacer(),
          Text(usd(t.netPnlUsd, signed: true),
              style: TextStyle(color: pnlColor, fontWeight: FontWeight.w800, fontSize: 16)),
        ]),
      ]),
    );
  }
}

class _Cell extends StatelessWidget {
  const _Cell(this.k, this.v);

  final String k;
  final String v;

  @override
  Widget build(BuildContext context) {
    return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Text(k, style: const TextStyle(color: AppColors.muted, fontSize: 11.5)),
      const SizedBox(height: 2),
      Text(v, style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600)),
    ]);
  }
}

class TradeDetailScreen extends StatelessWidget {
  const TradeDetailScreen({super.key, required this.t});

  final Trade t;

  @override
  Widget build(BuildContext context) {
    final pnlColor = t.netPnlUsd >= 0 ? AppColors.green : AppColors.red;
    return Scaffold(
      appBar: AppBar(title: Text('Trade #${t.id}')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
        children: [
          AppCard(
            child: Column(children: [
              Row(children: [
                SidePill(t.side),
                const SizedBox(width: 10),
                Expanded(child: Text(t.instrument, style: const TextStyle(fontWeight: FontWeight.w700))),
                if (t.isTest) const Tag('TEST'),
              ]),
              const SizedBox(height: 18),
              Text(usd(t.netPnlUsd, signed: true),
                  style: TextStyle(fontSize: 34, fontWeight: FontWeight.w800, color: pnlColor)),
              const Text('Net realised P&L after fees', style: TextStyle(color: AppColors.muted, fontSize: 12.5)),
              const SizedBox(height: 6),
            ]),
          ),
          const SectionTitle('Execution'),
          AppCard(
            child: Column(children: [
              KV('Status', label(t.status)),
              KV('Exit reason', label(t.exitReason)),
              KV('Contracts filled', '${t.contracts}'),
              KV('Contracts requested', '${t.requestedContracts}${t.partialFill ? ' (partial fill)' : ''}'),
              KV('Allocation (10%)', usd(t.allocationUsd)),
              KV('Model confidence', pct(t.modelProbability, digits: 2)),
            ]),
          ),
          const SectionTitle('Prices & timing'),
          AppCard(
            child: Column(children: [
              KV('Entry price', btc(t.entryPriceBtc)),
              KV('Exit price', btc(t.exitPriceBtc)),
              KV('Entry index', usd(t.entryIndexUsd)),
              KV('Signal', dateTime(t.signalMs)),
              KV('Entry fill', timeMs(t.entryFillMs)),
              KV('Exit fill', timeMs(t.exitFillMs)),
              KV('Holding duration', duration(t.holdingMs)),
            ]),
          ),
          const SectionTitle('Money'),
          AppCard(
            child: Column(children: [
              KV('Investment', usd(t.entryCostUsd)),
              KV('Exit value', usd(t.exitValueUsd)),
              KV('Gross P&L', usd(t.grossPnlUsd, signed: true)),
              KV('Entry fee', usd(t.entryFeeUsd)),
              KV('Exit fee', usd(t.exitFeeUsd)),
              KV('Net P&L', usd(t.netPnlUsd, signed: true), color: pnlColor, bold: true),
              KV('Balance before', usd(t.balanceBeforeUsd)),
              KV('Balance after', usd(t.balanceAfterUsd)),
            ]),
          ),
        ],
      ),
    );
  }
}

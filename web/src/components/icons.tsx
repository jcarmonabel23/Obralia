import {
  IconLayoutDashboard, IconBuildingSkyscraper, IconTimeline, IconReceipt, IconTrendingUp, IconFlag, IconDatabase, IconBooks,
  IconPackages, IconListDetails, IconCategory, IconRulerMeasure, IconSettings, IconBuilding, IconAdjustments,
  IconCurrencyDollar, IconShieldLock, IconUsers, IconHistory, IconBuildingCommunity, IconIdBadge, IconApps, IconPoint, IconCalculator, IconChartGantt, IconChartLine, IconChartBar,
} from '@tabler/icons-react';
import type { Icon } from '@tabler/icons-react';

const MAP: Record<string, Icon> = {
  'layout-dashboard': IconLayoutDashboard, 'building-skyscraper': IconBuildingSkyscraper, timeline: IconTimeline, receipt: IconReceipt,
  'trending-up': IconTrendingUp, flag: IconFlag, database: IconDatabase, books: IconBooks, packages: IconPackages, 'list-details': IconListDetails,
  category: IconCategory, 'ruler-measure': IconRulerMeasure, settings: IconSettings, building: IconBuilding,
  adjustments: IconAdjustments, 'currency-dollar': IconCurrencyDollar, 'shield-lock': IconShieldLock, users: IconUsers, history: IconHistory,
  'building-community': IconBuildingCommunity, 'id-badge': IconIdBadge, apps: IconApps, calculator: IconCalculator,
  'chart-gantt': IconChartGantt, 'chart-line': IconChartLine, 'chart-bar': IconChartBar,
};

export function ModuleIcon({ name, size = 18 }: { name: string | null; size?: number }) {
  const C = (name && MAP[name]) || IconPoint;
  return <C size={size} stroke={1.6} />;
}

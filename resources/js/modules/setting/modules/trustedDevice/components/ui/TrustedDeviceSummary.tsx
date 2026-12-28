import type { JSX } from "react";

import { usePage } from "@inertiajs/react";

import { ChevronRight, Circle } from "lucide-react";
import { LabelList, RadialBar, RadialBarChart } from "recharts";

import type { TrustedDeviceStats } from "@/modules/setting/modules/trustedDevice/types/trustedDevice";

import { Button } from "@/shared/components/shadcn/ui/button";
import {
  Card,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
} from "@/shared/components/shadcn/ui/card";
import {
  ChartContainer,
  ChartTooltip,
  ChartTooltipContent,
} from "@/shared/components/shadcn/ui/chart";
import type { ChartConfig } from "@/shared/components/shadcn/ui/chart";

import { useTranslation } from "@/shared/hooks";

import { cn } from "@/shared/lib";
import { type IconColorVariant, iconColorVariants } from "@/shared/lib/styling";

interface TrustedDeviceSummaryDatum {
  estado: "activos" | "porExpirar" | "inactivos" | "revocados";
  label: string;
  cantidad: number;
  fill: string;
}

const colorVariantForEstado: Record<TrustedDeviceSummaryDatum["estado"], IconColorVariant> = {
  activos: "green",
  porExpirar: "amber",
  inactivos: "gray",
  revocados: "red",
};

/**
 * Chart colors per state; the labels are added in the component, in the active language.
 */
const chartThemes = {
  activos: { light: "oklch(0.723 0.219 149.579)", dark: "oklch(0.792 0.209 151.711)" },
  porExpirar: { light: "oklch(0.769 0.188 70.08)", dark: "oklch(0.828 0.189 84.429)" },
  inactivos: { light: "oklch(0.551 0.027 264.364)", dark: "oklch(0.707 0.022 261.325)" },
  revocados: { light: "oklch(0.637 0.237 25.331)", dark: "oklch(0.704 0.191 22.216)" },
};

interface TrustedDeviceSummaryProps {
  onOpenSummary: () => void;
}

function TrustedDeviceSummary({ onOpenSummary }: TrustedDeviceSummaryProps): JSX.Element {
  const { t } = useTranslation();
  const { stats } = usePage<{ stats: TrustedDeviceStats }>().props;

  const chartConfig = {
    cantidad: { label: t("setting/trusted-devices.summary.devices") },
    activos: { label: t("setting/trusted-devices.summary.active"), theme: chartThemes.activos },
    porExpirar: {
      label: t("setting/trusted-devices.summary.expiring_soon"),
      theme: chartThemes.porExpirar,
    },
    inactivos: {
      label: t("setting/trusted-devices.summary.inactive"),
      theme: chartThemes.inactivos,
    },
    revocados: {
      label: t("setting/trusted-devices.summary.revoked"),
      theme: chartThemes.revocados,
    },
  } satisfies ChartConfig;

  const chartData: TrustedDeviceSummaryDatum[] = [
    {
      estado: "activos",
      label: t("setting/trusted-devices.summary.active"),
      cantidad: Math.max(0, stats.active - stats.expiringSoon),
      fill: "var(--color-activos)",
    },
    {
      estado: "porExpirar",
      label: t("setting/trusted-devices.summary.expiring_soon"),
      cantidad: stats.expiringSoon,
      fill: "var(--color-porExpirar)",
    },
    {
      estado: "inactivos",
      label: t("setting/trusted-devices.summary.inactive"),
      cantidad: stats.inactive,
      fill: "var(--color-inactivos)",
    },
    {
      estado: "revocados",
      label: t("setting/trusted-devices.summary.revoked"),
      cantidad: stats.revoked,
      fill: "var(--color-revocados)",
    },
  ];

  return (
    <Card className="flex flex-col shadow-xs">
      <CardHeader className="items-center pb-0">
        <h2 className="text-lg leading-none font-semibold tracking-tight">
          {t("setting/trusted-devices.summary.title")}
        </h2>
        <CardDescription className="text-xs font-normal">
          {t("setting/trusted-devices.summary.description")}
        </CardDescription>
      </CardHeader>
      <CardContent className="flex flex-1 items-center gap-4 pb-0">
        <ChartContainer config={chartConfig} className="aspect-square max-h-45 w-45 shrink-0">
          <RadialBarChart
            data={chartData}
            startAngle={-90}
            endAngle={380}
            innerRadius={20}
            outerRadius={75}
          >
            <ChartTooltip
              cursor={false}
              content={<ChartTooltipContent hideLabel nameKey="estado" />}
            />

            <RadialBar dataKey="cantidad" background>
              <LabelList
                position="insideStart"
                dataKey="label"
                className="capitalize mix-blend-luminosity"
                fill="white"
                fontSize={12}
              />
            </RadialBar>
          </RadialBarChart>
        </ChartContainer>

        <ul className="flex flex-1 flex-col justify-center gap-3" role="list">
          {chartData.map((item) => {
            const colorVariant = colorVariantForEstado[item.estado];

            return (
              <li className="flex items-center gap-2" key={item.estado}>
                <div
                  aria-hidden="true"
                  className={cn(
                    "flex h-5 w-5 shrink-0 rounded-md p-1",
                    iconColorVariants[colorVariant].iconBgClass,
                  )}
                >
                  <Circle
                    className={cn(
                      "h-3 w-3 fill-current",
                      iconColorVariants[colorVariant].iconFgClass,
                    )}
                  />
                </div>

                <div className="flex flex-col leading-tight">
                  <span className="text-xs">{item.label}</span>
                  <span className="text-sm font-medium text-muted-foreground">{item.cantidad}</span>
                </div>
              </li>
            );
          })}
        </ul>
      </CardContent>

      <CardFooter className="mx-auto">
        <Button variant="link" className="text-blue-700 dark:text-blue-500" onClick={onOpenSummary}>
          {t("setting/trusted-devices.summary.view_details")}
          <ChevronRight className="h-4 w-4" />
        </Button>
      </CardFooter>
    </Card>
  );
}

export default TrustedDeviceSummary;

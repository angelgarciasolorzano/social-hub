import type { JSX } from "react";

import { Link } from "@inertiajs/react";

import { Info, type LucideIcon, OctagonAlert, TriangleAlert } from "lucide-react";

import {
  AnnouncementType,
  type AnnouncementTypeValues,
} from "@/modules/announcement/enums/announcementType";
import type { Announcement } from "@/modules/announcement/types/announcement";
import { recordAnnouncementClick } from "@/modules/announcement/utils/announcementClick";

import { Button } from "@/shared/components/shadcn/ui/button";

import { cn } from "@/shared/lib/utils";

interface AnnouncementTypeStyle {
  badgeClassName: string;
  Icon: LucideIcon;
  iconClassName: string;
}

export const announcementTypeStyles: Record<AnnouncementTypeValues, AnnouncementTypeStyle> = {
  [AnnouncementType.CRITICAL]: {
    badgeClassName: "bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-300",
    Icon: OctagonAlert,
    iconClassName: "bg-red-50 text-red-600 dark:bg-red-950 dark:text-red-400",
  },
  [AnnouncementType.INFO]: {
    badgeClassName: "bg-sky-50 text-sky-700 dark:bg-sky-950 dark:text-sky-300",
    Icon: Info,
    iconClassName: "bg-sky-50 text-sky-600 dark:bg-sky-950 dark:text-sky-400",
  },
  [AnnouncementType.WARNING]: {
    badgeClassName: "bg-amber-50 text-amber-700 dark:bg-amber-950 dark:text-amber-300",
    Icon: TriangleAlert,
    iconClassName: "bg-amber-50 text-amber-600 dark:bg-amber-950 dark:text-amber-400",
  },
};

interface AnnouncementTypeIconProps {
  announcement: Announcement;
}

export function AnnouncementTypeIcon(props: AnnouncementTypeIconProps): JSX.Element {
  const { announcement } = props;

  const { Icon, iconClassName } = announcementTypeStyles[announcement.type];

  return (
    <span
      className={cn("flex size-8 shrink-0 items-center justify-center rounded-lg", iconClassName)}
    >
      <Icon aria-hidden="true" className="size-4" />
    </span>
  );
}

interface AnnouncementBadgeProps {
  announcement: Announcement;
  label: string;
}

export function AnnouncementBadge(props: AnnouncementBadgeProps): JSX.Element {
  const { announcement, label } = props;

  const { badgeClassName } = announcementTypeStyles[announcement.type];

  return (
    <span
      className={cn(
        "inline-flex w-fit items-center rounded-full px-2 py-0.5 text-xs font-semibold",
        badgeClassName,
      )}
    >
      {label}
    </span>
  );
}

interface AnnouncementBodyProps {
  announcement: Announcement;
  className?: string;
}

export function AnnouncementBody(props: AnnouncementBodyProps): JSX.Element {
  const { announcement, className } = props;

  return (
    <div
      className={cn(
        "text-sm leading-relaxed text-muted-foreground [&_a]:underline [&_h2]:font-semibold [&_h2]:text-foreground [&_h3]:font-semibold [&_h3]:text-foreground [&_ol]:list-decimal [&_ol]:pl-5 [&_strong]:text-foreground [&_ul]:list-disc [&_ul]:pl-5",
        className,
      )}
      dangerouslySetInnerHTML={{ __html: announcement.bodyHtml }}
      lang={announcement.locale}
    />
  );
}

interface AnnouncementButtonProps {
  announcement: Announcement;
  onAction?: () => void;
  variant?: "default" | "outline";
}

export function AnnouncementButton(props: AnnouncementButtonProps): JSX.Element | null {
  const { announcement, onAction, variant = "outline" } = props;

  const { buttonLabel, buttonUrl } = announcement;

  if (buttonLabel === null || buttonUrl === null) {
    return null;
  }

  const handleClick = (): void => {
    recordAnnouncementClick(announcement.id);
    onAction?.();
  };

  return (
    <Button asChild size="sm" variant={variant}>
      {buttonUrl.startsWith("/") ? (
        <Link href={buttonUrl} lang={announcement.locale} onClick={handleClick}>
          {buttonLabel}
        </Link>
      ) : (
        <a
          href={buttonUrl}
          lang={announcement.locale}
          onClick={handleClick}
          rel="noopener noreferrer"
          target="_blank"
        >
          {buttonLabel}
        </a>
      )}
    </Button>
  );
}

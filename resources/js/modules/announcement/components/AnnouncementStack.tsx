import { type JSX, useState } from "react";

import { ChevronLeft, ChevronRight, X } from "lucide-react";

import {
  AnnouncementBody,
  AnnouncementButton,
  AnnouncementTypeIcon,
} from "@/modules/announcement/components/AnnouncementContent";
import type { Translate } from "@/modules/announcement/hooks/useAnnouncementDismiss";
import { type Announcement, AnnouncementType } from "@/modules/announcement/types/announcement";

import { Button } from "@/shared/components/shadcn/ui/button";

import { cn } from "@/shared/lib/utils";

const MAX_PEEKING_CARDS = 2;

interface AnnouncementStackProps {
  announcements: Announcement[];
  onClose: (announcement: Announcement) => void;
  onCloseAll: (announcements: Announcement[]) => void;
  t: Translate;
}

function AnnouncementStack(props: AnnouncementStackProps): JSX.Element | null {
  const { announcements, onClose, onCloseAll, t } = props;

  const [selectedIndex, setSelectedIndex] = useState<number>(0);

  const shownIndex = Math.min(selectedIndex, announcements.length - 1);
  const shownAnnouncement = announcements.at(shownIndex);

  if (shownAnnouncement === undefined) {
    return null;
  }

  const hasSeveral = announcements.length > 1;
  const peekingCardCount = Math.min(announcements.length - 1, MAX_PEEKING_CARDS);

  return (
    <div
      aria-label={t("announcement/system.region")}
      className="fixed top-20 left-1/2 z-50 w-[min(28rem,calc(100vw-2rem))] -translate-x-1/2"
      role="region"
    >
      {Array.from({ length: peekingCardCount }, (_peekingCard, peekIndex) => (
        <div
          aria-hidden="true"
          className={cn(
            "absolute inset-x-0 top-0 h-full rounded-xl border bg-card shadow-sm",
            peekIndex === 0
              ? "translate-y-2 scale-[0.97] opacity-80"
              : "translate-y-4 scale-[0.94] opacity-60",
          )}
          key={peekIndex}
          style={{ zIndex: -1 - peekIndex }}
        />
      ))}

      <div className="relative overflow-hidden rounded-xl border bg-card text-card-foreground shadow-lg">
        {hasSeveral && (
          <div className="flex items-center gap-1 border-b py-1.5 pr-2 pl-4">
            <span className="text-xs font-semibold text-muted-foreground">
              {t("announcement/system.counter", {
                current: shownIndex + 1,
                total: announcements.length,
              })}
            </span>

            <span className="flex-1" />

            <Button
              aria-label={t("announcement/system.previous")}
              disabled={shownIndex === 0}
              onClick={() => {
                setSelectedIndex(shownIndex - 1);
              }}
              size="icon-sm"
              type="button"
              variant="ghost"
            >
              <ChevronLeft />
            </Button>

            <Button
              aria-label={t("announcement/system.next")}
              disabled={shownIndex === announcements.length - 1}
              onClick={() => {
                setSelectedIndex(shownIndex + 1);
              }}
              size="icon-sm"
              type="button"
              variant="ghost"
            >
              <ChevronRight />
            </Button>

            <Button
              className="text-xs"
              onClick={() => {
                onCloseAll(announcements);
              }}
              size="sm"
              type="button"
              variant="ghost"
            >
              {t("announcement/system.close_all")}
            </Button>
          </div>
        )}

        <AnnouncementStackNotice announcement={shownAnnouncement} onClose={onClose} t={t} />

        {hasSeveral && (
          <div aria-hidden="true" className="flex gap-1 pb-3 pl-15">
            {announcements.map((announcement, announcementIndex) => (
              <span
                className={cn(
                  "h-1 rounded-full transition-all",
                  announcementIndex === shownIndex ? "w-4 bg-foreground" : "w-1.5 bg-border",
                )}
                key={announcement.id}
              />
            ))}
          </div>
        )}
      </div>
    </div>
  );
}

interface AnnouncementStackNoticeProps {
  announcement: Announcement;
  onClose: (announcement: Announcement) => void;
  t: Translate;
}

function AnnouncementStackNotice(props: AnnouncementStackNoticeProps): JSX.Element {
  const { announcement, onClose, t } = props;

  return (
    <div
      className="relative flex gap-3 p-4 pr-12"
      role={announcement.type === AnnouncementType.CRITICAL ? "alert" : "status"}
    >
      <AnnouncementTypeIcon announcement={announcement} />

      <div className="min-w-0 flex-1 space-y-1">
        <p className="text-sm font-semibold" lang={announcement.locale}>
          {announcement.title}
        </p>

        <AnnouncementBody announcement={announcement} />

        <div className="pt-1 empty:hidden">
          <AnnouncementButton announcement={announcement} />
        </div>
      </div>

      <Button
        aria-label={t("announcement/system.close_named", { title: announcement.title })}
        className="absolute top-2.5 right-2.5 text-muted-foreground"
        onClick={() => {
          onClose(announcement);
        }}
        size="icon-sm"
        type="button"
        variant="ghost"
      >
        <X />
      </Button>
    </div>
  );
}

export default AnnouncementStack;

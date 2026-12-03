import { type JSX, useState } from "react";

import { ChevronLeft, ChevronRight, Megaphone, X } from "lucide-react";

import {
  AnnouncementBadge,
  AnnouncementBody,
  AnnouncementButton,
} from "@/modules/announcement/components/AnnouncementContent";
import type { Translate } from "@/modules/announcement/hooks/useAnnouncementDismiss";
import type { Announcement } from "@/modules/announcement/types/announcement";

import { Button } from "@/shared/components/shadcn/ui/button";

interface AnnouncementFeedCardProps {
  announcements: Announcement[];
  onClose: (announcement: Announcement) => void;
  t: Translate;
}

function AnnouncementFeedCard(props: AnnouncementFeedCardProps): JSX.Element | null {
  const { announcements, onClose, t } = props;

  const [selectedIndex, setSelectedIndex] = useState<number>(0);

  const shownIndex = Math.min(selectedIndex, announcements.length - 1);
  const shownAnnouncement = announcements.at(shownIndex);

  if (shownAnnouncement === undefined) {
    return null;
  }

  const hasSeveral = announcements.length > 1;

  return (
    <section
      aria-label={t("announcement/system.feed_title")}
      className="overflow-hidden rounded-xl border bg-card text-card-foreground"
    >
      <div className="flex items-center gap-1 border-b py-1.5 pr-2 pl-4">
        <Megaphone aria-hidden="true" className="size-4 text-muted-foreground" />

        <span className="ml-1 text-sm font-semibold">{t("announcement/system.feed_title")}</span>

        <span className="flex-1" />

        {hasSeveral && (
          <>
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

            <span className="min-w-12 text-center text-xs text-muted-foreground">
              {t("announcement/system.counter", {
                current: shownIndex + 1,
                total: announcements.length,
              })}
            </span>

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
          </>
        )}

        <Button
          aria-label={t("announcement/system.close_named", { title: shownAnnouncement.title })}
          className="text-muted-foreground"
          onClick={() => {
            onClose(shownAnnouncement);
          }}
          size="icon-sm"
          type="button"
          variant="ghost"
        >
          <X />
        </Button>
      </div>

      <div className="flex gap-4 p-4">
        {shownAnnouncement.imageUrl !== null && (
          <img
            alt=""
            className="hidden size-24 shrink-0 rounded-lg object-cover sm:block"
            src={shownAnnouncement.imageUrl}
          />
        )}

        <div className="min-w-0 flex-1 space-y-1.5">
          <AnnouncementBadge
            announcement={shownAnnouncement}
            label={t(`announcement/system.categories.${shownAnnouncement.category}`)}
          />

          <p className="font-semibold" lang={shownAnnouncement.locale}>
            {shownAnnouncement.title}
          </p>

          <AnnouncementBody announcement={shownAnnouncement} />

          <div className="pt-1 empty:hidden">
            <AnnouncementButton
              announcement={shownAnnouncement}
              onAction={() => {
                onClose(shownAnnouncement);
              }}
            />
          </div>
        </div>
      </div>
    </section>
  );
}

export default AnnouncementFeedCard;

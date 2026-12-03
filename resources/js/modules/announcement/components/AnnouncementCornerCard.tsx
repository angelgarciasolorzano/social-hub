import type { JSX } from "react";

import { X } from "lucide-react";

import {
  AnnouncementBadge,
  AnnouncementBody,
  AnnouncementButton,
} from "@/modules/announcement/components/AnnouncementContent";
import type { Translate } from "@/modules/announcement/hooks/useAnnouncementDismiss";
import type { Announcement } from "@/modules/announcement/types/announcement";

import { Button } from "@/shared/components/shadcn/ui/button";

import { cn } from "@/shared/lib/utils";

interface AnnouncementCornerCardProps {
  announcement: Announcement;
  onClose: (announcement: Announcement) => void;
  t: Translate;
}

function AnnouncementCornerCard(props: AnnouncementCornerCardProps): JSX.Element {
  const { announcement, onClose, t } = props;

  const close = (): void => {
    onClose(announcement);
  };

  return (
    <div
      aria-label={t("announcement/system.region")}
      className="fixed right-6 bottom-6 z-50 w-[min(20.5rem,calc(100vw-2rem))] overflow-hidden rounded-2xl border bg-card text-card-foreground shadow-xl"
      role="region"
    >
      {announcement.imageUrl !== null && (
        <img
          alt=""
          className="aspect-16/7 w-full border-b object-cover"
          src={announcement.imageUrl}
        />
      )}

      <Button
        aria-label={t("announcement/system.close_named", { title: announcement.title })}
        className={cn(
          "absolute top-2 right-2 rounded-full text-muted-foreground",
          announcement.imageUrl !== null && "bg-background/90 hover:bg-background",
        )}
        onClick={close}
        size="icon-sm"
        type="button"
        variant="ghost"
      >
        <X />
      </Button>

      <div className="space-y-2 p-4" role="status">
        <AnnouncementBadge
          announcement={announcement}
          label={t(`announcement/system.categories.${announcement.category}`)}
        />

        <p className="pr-8 text-[0.95rem] leading-snug font-semibold" lang={announcement.locale}>
          {announcement.title}
        </p>

        <AnnouncementBody announcement={announcement} />

        <div className="flex flex-wrap gap-2 pt-2">
          <AnnouncementButton announcement={announcement} onAction={close} variant="default" />

          <Button onClick={close} size="sm" type="button" variant="outline">
            {t("announcement/system.not_now")}
          </Button>
        </div>
      </div>
    </div>
  );
}

export default AnnouncementCornerCard;
